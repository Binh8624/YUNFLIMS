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
            $this->customerPayments(),
            $this->pendingRefundTransfers(),
            $this->scheduler(),
            $this->queue(),
            $this->failedJobs(),
            $this->emails(),
            $this->stalePayments(),
            $this->backup(),
            $this->logs(),
        ];
    }

    private function customerPayments(): array
    {
        $label = 'Cách thanh toán cho khách';
        $gateways = collect(app(\App\Services\Payment\PaymentService::class)->gatewaysFor(null))->pluck('label');
        if ($gateways->isEmpty()) {
            return $this->row('customer_payments', $label, 'fail',
                'Chưa có cách thanh toán nào cho khách. Khách vẫn chọn và giữ được ghế nhưng không trả tiền được.',
                'Điền VIETQR_BANK, VIETQR_ACCOUNT_NO, VIETQR_ACCOUNT_NAME (hoặc khóa MoMo/VNPay) trong .env. Xem docs/VIETQR.md.');
        }

        return $this->row('customer_payments', $label, 'ok', 'Khách đang trả được bằng: '.$gateways->implode(', ').'.');
    }

    private function pendingRefundTransfers(): array
    {
        $refunds = \App\Models\PaymentRefund::query()->waitingManualPayout();
        $count = (clone $refunds)->count();

        return $this->row('refund_transfers', 'Tiền rạp cần trả lại khách', $count === 0 ? 'ok' : 'warn',
            $count === 0
                ? 'Không còn khoản nào phải trả lại khách.'
                : $count.' khoản, tổng '.number_format((float) $refunds->sum('amount'), 0, ',', '.').' đ: vé hoặc đồ ăn đã hủy, rạp chưa trả tiền cho khách. Xem mục "Trả tiền cho khách".');
    }

    private function scheduler(): array
    {
        $label = 'Tác vụ tự động';
        $last = Cache::get(self::HEARTBEAT_RECONCILE);
        if (! $last) {
            return $this->row('scheduler', $label, 'fail',
                'Chưa chạy. Hệ thống chưa tự kiểm tra thanh toán, trả ghế hết hạn và gửi email nhắc giờ chiếu theo lịch. Trang web vẫn tự làm khi có người truy cập, nhưng nên nhờ kỹ thuật viên bật.',
                'Chạy lệnh: php artisan schedule:work (để cửa sổ này luôn mở), hoặc tạo cron chạy "php artisan schedule:run" mỗi phút.');
        }
        $age = Carbon::parse($last)->diffInMinutes(now());

        return $this->row('scheduler', $label, $age <= 5 ? 'ok' : 'fail',
            'Lần chạy gần nhất lúc '.Carbon::parse($last)->format('H:i:s d/m').' ('.(int) $age.' phút trước).'.($age > 5 ? ' Đã ngừng chạy, cần bật lại.' : ''),
            $age > 5 ? 'Chạy lại lệnh: php artisan schedule:work' : null);
    }

    private function queue(): array
    {
        $label = 'Gửi email trong nền';
        $connection = config('queue.default');
        if (config('mail.send_now', true) && $connection !== 'sync') {
            return $this->row('queue', $label, 'ok',
                'Email vé được gửi ngay sau khi khách thanh toán, không cần chương trình chạy nền. Email gửi lỗi được tự thử lại 5 phút một lần.');
        }
        if ($connection === 'sync') {
            return $this->row('queue', $label, 'warn',
                'Email được gửi ngay khi khách bấm, nên trang có thể chậm vài giây nếu hộp thư gửi đi phản hồi chậm.',
                'QUEUE_CONNECTION=sync. Có thể đổi sang database và chạy php artisan queue:work.');
        }
        if ($connection !== 'database') {
            return $this->row('queue', $label, 'ok', 'Đang hoạt động.');
        }
        $pending = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $age = $oldest ? now()->timestamp - (int) $oldest : 0;
        $status = $pending === 0 || $age < 600 ? 'ok' : 'fail';

        return $this->row('queue', $label, $status,
            $status === 'ok'
                ? ($pending === 0 ? 'Không có email nào đang chờ gửi.' : $pending.' email đang được gửi.')
                : $pending.' email đang kẹt, lâu nhất đã chờ '.intdiv($age, 60).' phút. Khách chưa nhận được email vé.',
            $status === 'fail' ? 'Bộ gửi nền chưa chạy. Chạy lệnh: php artisan queue:work (để cửa sổ này luôn mở).' : null);
    }

    private function failedJobs(): array
    {
        $count = DB::table('failed_jobs')->count();

        return $this->row('failed_jobs', 'Việc gửi bị lỗi', $count === 0 ? 'ok' : 'warn',
            $count === 0 ? 'Không có lỗi.' : $count.' lần gửi bị lỗi và đã dừng thử lại.',
            $count > 0 ? 'Xem: php artisan queue:failed · Thử lại: php artisan queue:retry all' : null);
    }

    private function emails(): array
    {
        $failed = EmailLog::query()->where('status', EmailLog::STATUS_FAILED)->where('created_at', '>=', now()->subDay())->count();
        $stuck = EmailLog::query()->where('status', EmailLog::STATUS_QUEUED)->where('created_at', '<', now()->subMinutes(15))->count();
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return $this->row('emails', 'Email cho khách', 'fail',
                'Email chưa gửi ra ngoài được vì chưa cài hộp thư gửi đi. Khách sẽ không nhận được email vé.',
                'Điền MAIL_MAILER=smtp, MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD (mật khẩu ứng dụng Gmail) trong tệp .env rồi chạy php artisan config:clear.');
        }
        $status = $failed > 0 || $stuck > 0 ? 'warn' : 'ok';

        return $this->row('emails', 'Email cho khách', $status,
            $status === 'ok' ? 'Email gửi bình thường.' : "{$failed} email gửi lỗi trong 24 giờ, {$stuck} email chờ quá 15 phút chưa gửi.",
            $failed > 0 ? 'Kiểm tra cấu hình MAIL_* trong .env (máy chủ gửi thư, tài khoản, mật khẩu ứng dụng).' : null);
    }

    private function stalePayments(): array
    {
        $stale = Payment::query()->where('status', 'pending')->where('created_at', '<', now()->subMinutes(30))->count();

        return $this->row('payments', 'Thanh toán online bị treo', $stale === 0 ? 'ok' : 'warn',
            $stale === 0 ? 'Không có giao dịch nào bị treo.' : $stale.' giao dịch khách đã mở cổng MoMo/VNPay hơn 30 phút mà chưa có kết quả.',
            $stale > 0 ? 'Hệ thống sẽ tự hủy và trả ghế. Có thể đối soát ngay: php artisan payments:reconcile' : null);
    }

    private function backup(): array
    {
        $label = 'Sao lưu dữ liệu';
        $dir = self::backupDirectory();
        $files = File::isDirectory($dir) ? collect(File::files($dir))->filter(fn ($f) => str_ends_with($f->getFilename(), '.sql.gz')) : collect();
        if ($files->isEmpty()) {
            return $this->row('backup', $label, 'fail',
                'Chưa có bản sao lưu nào. Nếu máy hỏng sẽ mất toàn bộ phim, lịch chiếu và đơn vé.',
                'Tạo bản sao lưu: php artisan db:backup (lưu tại '.$dir.').');
        }
        $latest = $files->sortByDesc(fn ($f) => $f->getMTime())->first();
        $hours = (now()->timestamp - $latest->getMTime()) / 3600;

        return $this->row('backup', $label, $hours <= 26 ? 'ok' : 'fail',
            'Bản gần nhất cách đây '.round($hours, 1).' giờ.'.($hours > 26 ? ' Đã quá 1 ngày chưa sao lưu.' : ''),
            'Tệp '.$latest->getFilename().' ('.round($latest->getSize() / 1024).' KB) trong '.$dir.'. Sao lưu ngay: php artisan db:backup');
    }

    private function logs(): array
    {
        $dir = storage_path('logs');
        $writable = is_writable($dir);
        $file = $dir.'/laravel.log';
        $size = is_file($file) ? filesize($file) : 0;
        $big = $size > 50 * 1024 * 1024;
        $status = ! $writable ? 'fail' : ($big ? 'warn' : 'ok');

        return $this->row('logs', 'Ghi nhật ký lỗi', $status,
            ! $writable ? 'Không ghi được nhật ký, khi có lỗi sẽ không tra cứu được nguyên nhân.' : ($big ? 'Tệp nhật ký quá lớn.' : 'Bình thường.'),
            'Thư mục storage/logs '.($writable ? 'ghi được' : 'KHÔNG ghi được').', laravel.log '.round($size / 1024).' KB'.($big ? '. Nên đặt LOG_STACK=daily.' : '.'));
    }

    /** detail: lời giải thích cho người vận hành; fix: hướng dẫn kỹ thuật (ẩn trên giao diện). */
    private function row(string $key, string $label, string $status, string $detail, ?string $fix = null): array
    {
        return compact('key', 'label', 'status', 'detail', 'fix');
    }
}
