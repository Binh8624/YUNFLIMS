<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Khôi phục một bản sao lưu (.sql.gz hoặc .sql) vào một database MỚI hoặc đang trống.
 * Không bao giờ ghi đè database đang có bảng (kể cả database đang chạy): sau khi kiểm tra bản khôi phục,
 * người vận hành tự đổi DB_DATABASE trong .env để chuyển sang. Chạy được trên Windows (không cần gunzip).
 */
class RestoreDatabase extends Command
{
    protected $signature = 'db:restore
        {file : Đường dẫn file .sql.gz hoặc .sql (vd. storage/app/backups/yunflims-20261211-020000.sql.gz)}
        {--target= : Tên database đích (mặc định: <database hiện tại>_restore)}
        {--force : Không hỏi xác nhận}';

    protected $description = 'Khôi phục bản sao lưu vào một database mới/trống (không ghi đè database đang có dữ liệu)';

    public function handle(): int
    {
        $connection = config('database.connections.'.config('database.default'));
        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('db:restore chỉ hỗ trợ MySQL/MariaDB.');

            return self::FAILURE;
        }

        $file = (string) $this->argument('file');
        if (! is_file($file) && is_file(base_path($file))) {
            $file = base_path($file);
        }
        if (! is_file($file) || ! preg_match('/\.sql(\.gz)?$/i', $file)) {
            $this->error('Không tìm thấy file .sql.gz/.sql: '.$this->argument('file'));

            return self::FAILURE;
        }

        $target = (string) ($this->option('target') ?: $connection['database'].'_restore');
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $target)) {
            $this->error('Tên database đích chỉ gồm chữ, số và dấu gạch dưới.');

            return self::FAILURE;
        }

        $tables = (int) DB::scalar('select count(*) from information_schema.tables where table_schema = ?', [$target]);
        if ($tables > 0) {
            $this->error("Database `$target` đang có $tables bảng. Lệnh này không ghi đè dữ liệu: hãy chọn --target là một database mới.");

            return self::FAILURE;
        }

        $this->line("Khôi phục $file");
        $this->line("vào database `$target` trên {$connection['host']}:{$connection['port']} (database đang chạy `{$connection['database']}` không bị đụng tới).");
        if (! $this->option('force') && ! $this->confirm('Tiếp tục?', true)) {
            return self::FAILURE;
        }

        DB::statement("create database if not exists `$target` character set utf8mb4 collate utf8mb4_unicode_ci");

        // compress.zlib:// đọc được cả file .gz lẫn .sql thường.
        $input = fopen('compress.zlib://'.$file, 'rb');
        $process = new Process([
            config('backup.mysql', 'mysql'),
            '--default-character-set=utf8mb4',
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--user='.$connection['username'],
            $target,
        ], null, ['MYSQL_PWD' => (string) $connection['password']], $input, 1800);
        $process->run();
        fclose($input);

        if (! $process->isSuccessful()) {
            $this->error('mysql lỗi: '.trim($process->getErrorOutput()));
            $this->line('Trên Windows/Laragon đặt BACKUP_MYSQL tới đường dẫn mysql.exe.');

            return self::FAILURE;
        }

        $rows = [];
        foreach (['users', 'movies', 'showtimes', 'bookings', 'payments', 'concession_orders', 'migrations'] as $table) {
            $exists = DB::scalar('select count(*) from information_schema.tables where table_schema = ? and table_name = ?', [$target, $table]);
            $rows[] = [$table, $exists ? DB::scalar("select count(*) from `$target`.`$table`") : '(không có)'];
        }
        $this->table(['Bảng', 'Số dòng'], $rows);
        $this->info("Đã khôi phục vào `$target`. Kiểm tra xong, muốn dùng bản này thì đổi DB_DATABASE=$target trong .env rồi chạy php artisan config:clear.");

        return self::SUCCESS;
    }
}
