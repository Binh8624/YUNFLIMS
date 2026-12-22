<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Kiểm tra môi trường cài đặt (Windows/Laragon hoặc Linux) trước khi chạy/trình diễn.
 * Chỉ đọc, không sửa dữ liệu. Thoát mã 1 nếu có mục LỖI.
 */
class AppDoctor extends Command
{
    protected $signature = 'app:doctor';

    protected $description = 'Kiểm tra PHP, extension, .env, DB, migration, storage, Vite build, mysqldump, queue, mail';

    private array $rows = [];

    public function handle(): int
    {
        $this->check('PHP >= 8.2', version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP '.PHP_VERSION);
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'curl', 'dom', 'xml', 'tokenizer', 'ctype', 'gd', 'zip'] as $ext) {
            $this->check("Extension $ext", extension_loaded($ext), extension_loaded($ext) ? 'đã bật' : 'Bật trong php.ini (Laragon: Menu > PHP > Extensions > '.$ext.')', $ext === 'zip' ? 'warn' : 'fail');
        }

        $this->check('APP_KEY', filled(config('app.key')), filled(config('app.key')) ? 'đã có' : 'Chạy: php artisan key:generate');
        $this->check('APP_ENV / APP_DEBUG', ! (app()->isProduction() && config('app.debug')), 'APP_ENV='.app()->environment().', APP_DEBUG='.(config('app.debug') ? 'true' : 'false').(app()->isProduction() && config('app.debug') ? ' (production KHÔNG được bật debug)' : ''));
        $this->check('APP_URL', filled(config('app.url')), (string) config('app.url').' (phải đúng địa chỉ đang mở trên trình duyệt, vd. http://yunflims.test)', 'warn');
        $this->check('Múi giờ', config('app.timezone') === 'Asia/Ho_Chi_Minh', (string) config('app.timezone'), 'warn');
        $this->check('Ngôn ngữ', config('app.locale') === 'vi', 'APP_LOCALE='.config('app.locale'), 'warn');

        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
            $version = DB::selectOne('select version() as v')->v ?? '?';
            $this->check('Kết nối MySQL', true, config('database.connections.mysql.database').' @ '.config('database.connections.mysql.host').' (MySQL '.$version.')');
        } catch (\Throwable $e) {
            $this->check('Kết nối MySQL', false, 'Không kết nối được: '.$e->getMessage().'. Kiểm tra Laragon đã Start All, DB_* trong .env, và đã tạo database.');
        }

        if ($dbOk && ! \Illuminate\Support\Facades\Schema::hasTable('migrations')) {
            $this->check('Migration', false, 'Database trống, chưa chạy migration: php artisan migrate');
            $dbOk = false;
        }
        if ($dbOk) {
            $ran = DB::table('migrations')->pluck('migration')->all();
            $files = collect(File::files(database_path('migrations')))->map(fn ($f) => $f->getFilenameWithoutExtension());
            $pending = $files->reject(fn ($name) => in_array($name, $ran, true))->values();
            $this->check('Migration', $pending->isEmpty(), $pending->isEmpty() ? count($ran).' migration đã chạy' : $pending->count().' migration chưa chạy: php artisan migrate', 'fail');
            $this->check('Dữ liệu rạp/phòng', DB::table('rooms')->exists(), DB::table('cinemas')->count().' rạp, '.DB::table('rooms')->count().' phòng'.(DB::table('rooms')->exists() ? '' : '. Chạy CinemaSeeder hoặc tạo trong admin'), 'warn');
            $admin = DB::table('users')->whereIn('role', ['super_admin', 'admin'])->exists();
            $this->check('Tài khoản quản trị', $admin, $admin ? 'đã có' : 'Chạy: php artisan admin:create-super-admin (hoặc DemoSeeder ở local)', 'warn');
        }

        $link = public_path('storage');
        // Windows tạo junction khi không có quyền Administrator: is_link()/is_dir() có thể trả false, nên kiểm bằng realpath().
        $linked = is_link($link) || file_exists($link) || realpath($link) !== false;
        $this->check('Storage link', $linked, $linked ? 'public/storage đã có' : 'Chạy: php artisan storage:link (thiếu thì ảnh đồ ăn lỗi 403/404)');
        foreach (['storage/logs', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/app/public', 'bootstrap/cache'] as $dir) {
            $this->check("Ghi được $dir", is_writable(base_path($dir)), is_writable(base_path($dir)) ? 'OK' : 'Thư mục không ghi được');
        }
        $manifest = public_path('build/manifest.json');
        $this->check('Vite build', is_file($manifest), is_file($manifest) ? 'public/build/manifest.json đã có' : 'Chạy: npm install && npm run build (thiếu thì mọi trang lỗi 500)');
        $this->check('Không có file "hot" của Vite', ! is_file(public_path('hot')), is_file(public_path('hot')) ? 'public/hot tồn tại: trang sẽ tải CSS/JS từ npm run dev. Tắt dev server thì xóa file này' : 'OK', 'warn');

        $dump = (string) config('backup.mysqldump', 'mysqldump');
        try {
            $process = new Process([$dump, '--version']);
            $process->setTimeout(10)->run();
            $ok = $process->isSuccessful();
            $detail = $ok ? trim($process->getOutput()) : 'Không chạy được "'.$dump.'". Đặt BACKUP_MYSQLDUMP tới mysqldump.exe (Laragon: C:\\laragon\\bin\\mysql\\mysql-8.x\\bin\\mysqldump.exe)';
        } catch (\Throwable $e) {
            $ok = false;
            $detail = 'Không chạy được "'.$dump.'": '.$e->getMessage();
        }
        $this->check('mysqldump (sao lưu)', $ok, $detail, 'warn');

        $client = (string) config('backup.mysql', 'mysql');
        try {
            $process = new Process([$client, '--version']);
            $process->setTimeout(10)->run();
            $ok = $process->isSuccessful();
            $detail = $ok ? trim($process->getOutput()) : 'Không chạy được "'.$client.'". Đặt BACKUP_MYSQL tới mysql.exe (Laragon: C:\\laragon\\bin\\mysql\\mysql-8.x\\bin\\mysql.exe)';
        } catch (\Throwable $e) {
            $ok = false;
            $detail = 'Không chạy được "'.$client.'": '.$e->getMessage();
        }
        $this->check('mysql client (khôi phục)', $ok, $detail, 'warn');

        $queue = (string) config('queue.default');
        $this->check('Queue', in_array($queue, ['database', 'sync', 'redis'], true), 'QUEUE_CONNECTION='.$queue.($queue === 'database'
            ? (config('mail.send_now', true)
                ? ' (email tự gửi ngay, không cần chạy chương trình nền)'
                : ' (MAIL_SEND_NOW=false nên cần chạy: php artisan queue:work)')
            : ''), 'warn');
        $mailer = (string) config('mail.default');
        $this->check('Mail', $mailer !== 'log' || ! app()->isProduction(), 'MAIL_MAILER='.$mailer.($mailer === 'log' ? ' (email chỉ ghi vào storage/logs, không gửi thật)' : ''), 'warn');
        $mock = (bool) config('payment.gateways.mock.enabled');
        $gateways = collect(config('payment.gateways'))->filter(fn ($g) => $g['enabled'] ?? false)->keys();
        $this->check('Cổng thanh toán', $gateways->isNotEmpty() && ! (app()->isProduction() && $mock), $gateways->isEmpty()
            ? 'Chưa bật cổng nào: khách không thanh toán được. Local: PAYMENT_MOCK_ENABLED=true'
            : 'Đang bật: '.$gateways->join(', ').(app()->isProduction() && $mock ? ' (mock bị khóa ở production)' : ''), 'warn');

        $this->table(['Mục', 'Kết quả', 'Chi tiết'], $this->rows);
        $fails = collect($this->rows)->where(1, 'LỖI')->count();
        $warns = collect($this->rows)->where(1, 'CẢNH BÁO')->count();
        $fails ? $this->error("$fails lỗi, $warns cảnh báo.") : $this->info("Không có lỗi, $warns cảnh báo.");

        return $fails ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $label, bool $ok, string $detail, string $failLevel = 'fail'): void
    {
        $this->rows[] = [$label, $ok ? 'OK' : ($failLevel === 'warn' ? 'CẢNH BÁO' : 'LỖI'), $detail];
    }
}
