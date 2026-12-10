<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Payment\PaymentService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Đối soát giao dịch pending với cổng thanh toán (bắt IPN thất lạc), hết hạn giao dịch treo và giải phóng ghế hết hạn';

    public function handle(PaymentService $payments): int
    {
        $reconciled = 0;
        $expired = 0;
        $timeoutMinutes = max(5, (int) config('payment.pending_timeout_minutes', 30));
        $graceMinutes = max(1, (int) config('payment.hold_grace_minutes', 5));

        Payment::where('status', Payment::STATUS_PENDING)
            ->where(function ($query) {
                $query->where('created_at', '<=', now()->subMinutes(2))
                    ->orWhereHas('booking', fn ($booking) => $booking
                        ->where('status', 'pending')
                        ->whereNotNull('hold_expires_at')
                        ->where('hold_expires_at', '<=', now()));
            })
            ->chunkById(100, function ($batch) use ($payments, $timeoutMinutes, $graceMinutes, &$reconciled, &$expired) {
                foreach ($batch as $payment) {
                    // Luôn hỏi cổng trước: nếu khách đã trả tiền mà IPN thất lạc thì xác nhận đơn,
                    // không trả ghế của một giao dịch hợp lệ.
                    $queried = false;
                    try {
                        $event = $payments->reconcile($payment);
                        $reconciled++;
                        // Chỉ tin khi cổng trả lời hợp lệ (đúng chữ ký) rằng giao dịch vẫn chưa thanh toán.
                        $queried = $event->currentOutcome === PaymentEvent::OUTCOME_PENDING;
                    } catch (Throwable $exception) {
                        // Cổng đã tắt hoặc lỗi mạng: không chặn các giao dịch khác.
                        report($exception);
                    }

                    $payment->refresh();
                    if ($payment->status !== Payment::STATUS_PENDING) {
                        continue;
                    }

                    $stale = $payment->created_at->lte(now()->subMinutes($timeoutMinutes));
                    // Khách bỏ dở cổng: hết giờ giữ ghế + thời gian ân hạn. Chỉ áp dụng khi đã hỏi
                    // được cổng; nếu không hỏi được thì chờ tới mốc timeout đầy đủ như trước.
                    $abandoned = $queried
                        && $payment->booking_id
                        && $payment->booking?->status === 'pending'
                        && $payment->booking->hold_expires_at
                        && $payment->booking->hold_expires_at->lte(now()->subMinutes($graceMinutes));

                    if (($stale || $abandoned) && $payments->expireStale($payment)) {
                        $expired++;
                    }
                }
            });

        $this->info("Đã đối soát {$reconciled} giao dịch pending, hết hạn {$expired} giao dịch treo.");

        $released = Booking::releaseExpiredHolds();
        $this->info("Đã giải phóng {$released} đơn giữ ghế hết hạn (chưa tính {$expired} đơn trả ghế do giao dịch cổng hết hạn).");

        // Nhịp tim cho system:health: biết scheduler còn chạy hay đã dừng.
        \Illuminate\Support\Facades\Cache::forever(\App\Support\SystemHealth::HEARTBEAT_RECONCILE, now()->toIso8601String());

        return self::SUCCESS;
    }
}
