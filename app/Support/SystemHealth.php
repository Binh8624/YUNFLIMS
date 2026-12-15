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
            return $this->row('scheduler', 'Tác vụ tự động định kỳ', 'fail', 'Chưa chạy lần nào (đối soát thanh toán, trả ghế hết hạn, nhắc giờ chiếu). Mở một cửa sổ lệnh và chạy: php artisan schedule:work');
        }
        $age = Carbon::parse($last)->diffInMinutes(now());

        return $this->row('scheduler', 'Tác vụ tự động định kỳ', $age <= 5 ? 'ok' : 'fail', 'Lần chạy gần nhất '.Carbon::parse($last)->format('d/m H:i:s').' ('.(int) $age.' phút trước).');
    }

    private function queue(): array
    {
        $connection = config('queue.default');
        if ($connection === 'sync') {
            return $this->row('queue', 'Hàng đợi', 'warn', 'Email được gửi ngay khi khách bấm (QUEUE_CONNECTION=sync): trang có thể chậm hơn nếu máy chủ email phản hồi chậm.');
        }
        if ($connection !== 'database') {
            return $this->row('queue', 'Hàng đợi', 'ok', 'Đang dùng hàng đợi '.$connection.'.');
        }
        $pending = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $age = $oldest ? now()->timestamp - (int) $oldest : 0;
        $status = $pending === 0 || $age < 600 ? 'ok' : 'fail';

        return $this->row('queue', 'Hàng đợi gửi email', $status, $pending.' việc đang chờ xử lý'.($oldest ? ', việc lâu nhất đã chờ '.intdiv($age, 60).' phút' : '').($status === 'fail' ? '. Có thể chưa bật bộ xử lý hàng đợi, chạy lệnh: php artisan queue:work' : '.'));
    }

    private function failedJobs(): array
    {
        $count = DB::table('failed_jobs')->count();

        return $this->row('failed_jobs', 'Việc xử lý bị lỗi', $count === 0 ? 'ok' : 'warn', $count.' việc bị lỗi'.($count > 0 ? ' (xem bằng lệnh: php artisan queue:failed).' : '.'));
    }

    private function emails(): array
    {
        $failed = EmailLog::query()->where('status', EmailLog::STATUS_FAILED)->where('created_at', '>=', now()->subDay())->count();
        $stuck = EmailLog::query()->where('status', EmailLog::STATUS_QUEUED)->where('created_at', '<', now()->subMinutes(15))->count();
        $status = $failed > 0 || $stuck > 0 ? 'warn' : 'ok';

        return $this->row('emails', 'Gửi email', $status, "{$failed} email gửi lỗi trong 24 giờ, {$stuck} email chờ gửi quá 15 phút.");
    }

    private function stalePayments(): array
    {
        $stale = Payment::query()->where('status', 'pending')->where('created_at', '<', now()->subMinutes(30))->count();

        return $this->row('payments', 'Giao dịch online treo', $stale === 0 ? 'ok' : 'warn', $stale.' giao dịch đang chờ cổng thanh toán quá 30 phút.');
    }

    private function backup(): array
    {
        $dir = self::backupDirectory();
        $files = File::isDirectory($dir) ? collect(File::files($dir))->filter(fn ($f) => str_ends_with($f->getFilename(), '.sql.gz')) : collect();
        if ($files->isEmpty()) {
            return $this->row('backup', 'Sao lưu cơ sở dữ liệu', 'fail', 'Chưa có bản sao lưu trong '.$dir.'. Tạo bản sao lưu bằng lệnh: php artisan db:backup');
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

        return $this->row('logs', 'Ghi nhật ký', $status, ($writable ? 'Thư mục storage/logs ghi được' : 'Thư mục storage/logs KHÔNG ghi được').', tệp nhật ký laravel.log '.round($size / 1024).' KB'.($size > 50 * 1024 * 1024 ? ' (nên đặt LOG_STACK=daily để chia nhật ký theo ngày).' : '.'));
    }

    private function row(string $key, string $label, string $status, string $detail): array
    {
        return compact('key', 'label', 'status', 'detail');
    }
}
