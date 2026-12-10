<?php

namespace App\Support;

use App\Models\EmailLog;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Kiểm tra vận hành: scheduler, hàng đợi, email, giao dịch treo, sao lưu DB, ghi log.
 * Mỗi mục trả về status ok / warn / fail để hiển thị ở dashboard và lệnh system:health.
 */
class SystemHealth
{
    public const HEARTBEAT_RECONCILE = 'heartbeat:payments:reconcile';

    public static function backupDirectory(): string
    {
        return (string) (config('backup.path') ?: storage_path('app/backups'));
    }

    /** @return array<int, array{key: string, label: string, status: string, detail: string}> */
    public function checks(): array
    {
        return [
            $this->scheduler(),
            $this->queue(),
            $this->failedJobs(),
            $this->emails(),
            $this->stalePayments(),
            $this->backup(),
            $this->logs(),
        ];
    }

    private function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT_RECONCILE);
        if (! $last) {
            return $this->row('scheduler', 'Scheduler (payments:reconcile)', 'fail', 'Chưa ghi nhận lần chạy nào. Cần chạy "php artisan schedule:work" (dev) hoặc cron "schedule:run" mỗi phút.');
        }
        $age = Carbon::parse($last)->diffInMinutes(now());

        return $this->row('scheduler', 'Scheduler (payments:reconcile)', $age <= 5 ? 'ok' : 'fail', 'Lần chạy gần nhất '.Carbon::parse($last)->format('d/m H:i:s').' ('.(int) $age.' phút trước).');
    }

    private function queue(): array
    {
        $connection = config('queue.default');
        if ($connection === 'sync') {
            return $this->row('queue', 'Hàng đợi', 'warn', 'QUEUE_CONNECTION=sync: email gửi ngay trong request (chậm hơn, lỗi SMTP làm chậm người dùng).');
        }
        if ($connection !== 'database') {
            return $this->row('queue', 'Hàng đợi', 'ok', 'Kết nối '.$connection.'.');
        }
        $pending = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $age = $oldest ? now()->timestamp - (int) $oldest : 0;
        $status = $pending === 0 || $age < 600 ? 'ok' : 'fail';

        return $this->row('queue', 'Hàng đợi (database)', $status, $pending.' job đang chờ'.($oldest ? ', job cũ nhất '.intdiv($age, 60).' phút' : '').($status === 'fail' ? '. Worker có thể chưa chạy: "php artisan queue:work".' : '.'));
    }

    private function failedJobs(): array
    {
        $count = DB::table('failed_jobs')->count();

        return $this->row('failed_jobs', 'Job thất bại', $count === 0 ? 'ok' : 'warn', $count.' job thất bại (xem "php artisan queue:failed").');
    }

    private function emails(): array
    {
        $failed = EmailLog::query()->where('status', EmailLog::STATUS_FAILED)->where('created_at', '>=', now()->subDay())->count();
        $stuck = EmailLog::query()->where('status', EmailLog::STATUS_QUEUED)->where('created_at', '<', now()->subMinutes(15))->count();
        $status = $failed > 0 || $stuck > 0 ? 'warn' : 'ok';

        return $this->row('emails', 'Email xác nhận', $status, "{$failed} email lỗi trong 24 giờ, {$stuck} email chờ quá 15 phút.");
    }

    private function stalePayments(): array
    {
        $stale = Payment::query()->where('status', 'pending')->where('created_at', '<', now()->subMinutes(30))->count();

        return $this->row('payments', 'Giao dịch online treo', $stale === 0 ? 'ok' : 'warn', $stale.' giao dịch "pending" quá 30 phút.');
    }

    private function backup(): array
    {
        $dir = self::backupDirectory();
        $files = File::isDirectory($dir) ? collect(File::files($dir))->filter(fn ($f) => str_ends_with($f->getFilename(), '.sql.gz')) : collect();
        if ($files->isEmpty()) {
            return $this->row('backup', 'Sao lưu cơ sở dữ liệu', 'fail', 'Chưa có bản sao lưu trong '.$dir.'. Chạy "php artisan db:backup".');
        }
        $latest = $files->sortByDesc(fn ($f) => $f->getMTime())->first();
        $hours = (now()->timestamp - $latest->getMTime()) / 3600;

        return $this->row('backup', 'Sao lưu cơ sở dữ liệu', $hours <= 26 ? 'ok' : 'fail', 'Bản mới nhất '.$latest->getFilename().' ('.round($hours, 1).' giờ trước, '.round($latest->getSize() / 1024).' KB).');
    }

    private function logs(): array
    {
        $dir = storage_path('logs');
        $writable = is_writable($dir);
        $file = $dir.'/laravel.log';
        $size = is_file($file) ? filesize($file) : 0;
        $status = ! $writable ? 'fail' : ($size > 50 * 1024 * 1024 ? 'warn' : 'ok');

        return $this->row('logs', 'Ghi log', $status, ($writable ? 'storage/logs ghi được' : 'storage/logs KHÔNG ghi được').', laravel.log '.round($size / 1024).' KB'.($size > 50 * 1024 * 1024 ? ' (nên đặt LOG_STACK=daily).' : '.'));
    }

    private function row(string $key, string $label, string $status, string $detail): array
    {
        return compact('key', 'label', 'status', 'detail');
    }
}
