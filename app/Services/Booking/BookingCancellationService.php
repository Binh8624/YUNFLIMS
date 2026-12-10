<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\PaymentRefund;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Payment\RefundService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hủy đơn theo yêu cầu của khách / nhân viên / quản trị: đơn chờ thanh toán thì
 * trả ghế, đơn đã thanh toán thì hoàn tiền qua cổng.
 */
class BookingCancellationService
{
    public const OUTCOME_RELEASED = 'released';

    public const OUTCOME_REFUNDED = 'refunded';

    public function __construct(
        private BookingReleaser $releaser,
        private RefundService $refunds,
    ) {}

    /**
     * Hủy đơn theo yêu cầu (khách, nhân viên hoặc quản trị).
     * Đơn chờ thanh toán: hủy và trả ghế. Đơn đã thanh toán: hoàn tiền qua cổng nếu được phép.
     *
     * @throws ValidationException với khóa "booking"
     */
    public function cancel(Booking $booking, User $actor, ?string $reason = null, bool $allowRefund = true): string
    {
        $needsRefund = DB::transaction(function () use ($booking, $actor, $reason, $allowRefund) {
            Showtime::whereKey($booking->showtime_id)->lockForUpdate()->first();
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'pending' && $locked->payment_status !== 'paid') {
                if ($this->releaser->hasPendingGatewayPayment($locked)) {
                    throw ValidationException::withMessages([
                        'booking' => 'Đơn đang có giao dịch thanh toán chờ cổng trả kết quả, chưa thể hủy.',
                    ]);
                }

                $this->releaser->releaseLocked($locked, [
                    'payment_status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->id,
                    'cancel_reason' => $reason,
                ], $reason ?: 'Booking đã bị hủy.', $actor->id);

                return false;
            }

            if ($locked->isPaid() && $allowRefund) {
                return true;
            }

            throw ValidationException::withMessages([
                'booking' => $locked->isPaid()
                    ? 'Đơn đã thanh toán cần quy trình hoàn tiền được duyệt.'
                    : 'Đơn này đã bị hủy hoặc không còn hủy được.',
            ]);
        });

        if (! $needsRefund) {
            return self::OUTCOME_RELEASED;
        }

        $refund = $this->refunds->request($booking, $actor, $reason);
        if ($refund->status !== PaymentRefund::STATUS_SUCCEEDED) {
            throw ValidationException::withMessages([
                'booking' => 'Cổng thanh toán chưa hoàn tiền thành công. Vé vẫn giữ nguyên, vui lòng thử lại sau.',
            ]);
        }

        return self::OUTCOME_REFUNDED;
    }
}
