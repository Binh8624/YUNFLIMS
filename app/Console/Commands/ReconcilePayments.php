<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Payment;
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

        Payment::where('status', Payment::STATUS_PENDING)
            ->where(function ($query) {
                $query->where('created_at', '<=', now()->subMinutes(2))
                    ->orWhereHas('booking', fn ($booking) => $booking
                        ->where('status', 'pending')
                        ->whereNotNull('hold_expires_at')
                        ->where('hold_expires_at', '<=', now()));
            })
            ->chunkById(100, function ($batch) use ($payments, $timeoutMinutes, &$reconciled, &$expired) {
                foreach ($batch as $payment) {
                    try {
                        $payments->reconcile($payment);
                        $reconciled++;
                    } catch (Throwable $exception) {
                        // Cổng đã tắt hoặc lỗi mạng: không chặn các giao dịch khác.
                        report($exception);
                    }

                    $payment->refresh();
                    if ($payment->status === Payment::STATUS_PENDING
                        && $payment->created_at->lte(now()->subMinutes($timeoutMinutes))
                        && $payments->expireStale($payment)) {
                        $expired++;
                    }
                }
            });

        $this->info("Đã đối soát {$reconciled} giao dịch pending, hết hạn {$expired} giao dịch treo.");

        $released = Booking::releaseExpiredHolds();
        $this->info("Đã giải phóng {$released} đơn giữ ghế hết hạn.");

        return self::SUCCESS;
    }
}
