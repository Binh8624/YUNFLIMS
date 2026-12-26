<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\LoyaltyPointTransaction;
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

    /** Đã hủy vé, rạp còn phải tự trả tiền (tiền mặt hoặc chuyển khoản) cho khách. */
    public const OUTCOME_REFUND_PENDING = 'refund_pending';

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
    public function cancel(Booking $booking, User $actor, ?string $reason = null, bool $allowRefund = true, bool $incident = false): string
    {
        $needsRefund = DB::transaction(function () use ($booking, $actor, $reason, $allowRefund) {
            Showtime::whereKey($booking->showtime_id)->lockForUpdate()->first();
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'pending' && $locked->payment_status !== 'paid') {
                // Chuyển khoản ngân hàng không có cổng trả kết quả: khách được tự hủy để trả ghế.
                // Nếu sau đó tiền vẫn về, quầy được báo và khoản tiền vào danh sách cần trả lại khách.
                $pendingOnlineGateway = \App\Models\Payment::where('booking_id', $locked->id)
                    ->where('status', \App\Models\Payment::STATUS_PENDING)
                    ->where('gateway', '!=', \App\Services\Payment\BankTransferGateway::NAME)
                    ->exists();
                if ($pendingOnlineGateway) {
                    throw ValidationException::withMessages([
                        'booking' => 'Đơn đang có giao dịch thanh toán chờ cổng trả kết quả, chưa thể hủy.',
                    ]);
                }

                $this->releaser->releaseLocked($locked, [
                    'payment_status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->id,
                    'cancel_reason' => $reason,
                ], $reason ?: 'Đơn vé đã bị hủy.', $actor->id);

                return false;
            }

            if ($locked->isPaid() && $allowRefund) {
                $this->assertPointsNotSpent($locked, $actor);

                return true;
            }

            throw ValidationException::withMessages([
                'booking' => $locked->isPaid()
                    ? 'Đơn đã thanh toán cần quy trình hoàn tiền được duyệt.'
                    : 'Đơn này đã bị hủy hoặc không còn hủy được.',
            ]);
        }, 3);

        if (! $needsRefund) {
            return self::OUTCOME_RELEASED;
        }

        $refund = $this->refunds->request($booking, $actor, $reason, $incident);
        if ($refund->isWaitingManualPayout()) {
            return self::OUTCOME_REFUND_PENDING;
        }
        if ($refund->status !== PaymentRefund::STATUS_SUCCEEDED) {
            throw ValidationException::withMessages([
                'booking' => 'Cổng thanh toán chưa hoàn tiền thành công. Vé vẫn giữ nguyên, vui lòng thử lại sau.',
            ]);
        }

        return self::OUTCOME_REFUNDED;
    }

    /**
     * Khách tự hủy đơn đã thanh toán: nếu điểm của đơn này đã được dùng để đổi voucher thì
     * không cho tự hoàn (số dư không đủ để thu hồi, khách sẽ giữ voucher miễn phí).
     * Quầy/quản trị vẫn hoàn được sau khi xử lý voucher.
     */
    private function assertPointsNotSpent(Booking $locked, User $actor): void
    {
        if ((int) $locked->user_id !== (int) $actor->id) {
            return;
        }

        $earned = (int) (LoyaltyPointTransaction::where('booking_id', $locked->id)
            ->where('type', LoyaltyPointTransaction::TYPE_EARN)
            ->value('points') ?? $locked->points_earned ?? 0);
        if ($earned > 0 && (int) User::whereKey($actor->id)->value('loyalty_points') < $earned) {
            throw ValidationException::withMessages([
                'booking' => 'Điểm tích lũy của đơn này đã được dùng để đổi quà nên không thể tự hủy online. Vui lòng liên hệ quầy vé để được hỗ trợ.',
            ]);
        }
    }
}
