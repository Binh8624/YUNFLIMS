<?php

namespace App\Console\Commands;

use App\Support\SystemHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Sao lưu MySQL bằng mysqldump thành storage/app/backups/*.sql.gz, giữ N bản mới nhất.
 * Chỉ đọc dữ liệu (--single-transaction), không khóa bảng InnoDB, không xóa dữ liệu.
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=14 : Số bản sao lưu giữ lại}';

    protected $description = 'Sao lưu cơ sở dữ liệu MySQL (mysqldump + gzip)';

    public function handle(): int
    {
        $connection = config('database.connections.'.config('database.default'));
        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('db:backup chỉ hỗ trợ MySQL/MariaDB.');

            return self::FAILURE;
        }

        $dir = SystemHealth::backupDirectory();
        File::ensureDirectoryExists($dir);
        $target = $dir.'/'.$connection['database'].'-'.now()->format('Ymd-His').'.sql.gz';

        $process = new Process([
            config('backup.mysqldump', 'mysqldump'),
            '--single-transaction',
            '--quick',
            '--routines',
            '--no-tablespaces',
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--user='.$connection['username'],
            $connection['database'],
        ], null, ['MYSQL_PWD' => (string) $connection['password']], null, 600);

        $gz = gzopen($target, 'wb6');
        $process->run(function ($type, $buffer) use ($gz) {
            if ($type === Process::OUT) {
                gzwrite($gz, $buffer);
            }
        });
        gzclose($gz);

        if (! $process->isSuccessful()) {
            File::delete($target);
            $this->error('mysqldump lỗi: '.trim($process->getErrorOutput()));
            $this->line('Trên Windows/Laragon đặt BACKUP_MYSQLDUMP tới đường dẫn mysqldump.exe.');

            return self::FAILURE;
        }

        $keep = max(1, (int) $this->option('keep'));
        collect(File::files($dir))
            ->filter(fn ($f) => str_ends_with($f->getFilename(), '.sql.gz'))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->slice($keep)
            ->each(fn ($f) => File::delete($f->getPathname()));

        $this->info('Đã sao lưu: '.$target.' ('.round(filesize($target) / 1024).' KB)');

        return self::SUCCESS;
    }
}
