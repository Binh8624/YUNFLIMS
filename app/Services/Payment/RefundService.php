<?php

namespace App\Services\Payment;

use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Services\Booking\BookingReleaser;
use App\Services\LoyaltyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RefundService
{
    public function __construct(
        private PaymentService $payments,
        private BookingReleaser $releaser,
        private LoyaltyService $loyalty,
    ) {
    }

    public const COUNTER_CASH = 'cash_counter';

    /**
     * Hoàn tiền một đơn đã thanh toán. Trả về null khi đơn bán tại quầy bằng tiền mặt
     * (hoàn tiền mặt trực tiếp, không qua cổng nên không có PaymentRefund).
     */
    public function request(Booking $booking, User $requester, ?string $reason = null): ?PaymentRefund
    {
        return DB::transaction(function () use ($booking, $requester, $reason) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $lockedBooking->load('showtime');

            if ($lockedBooking->status !== 'confirmed' || $lockedBooking->payment_status !== 'paid') {
                throw ValidationException::withMessages([
                    'booking' => 'Chỉ đơn đã thanh toán thành công mới thực hiện hoàn tiền.',
                ]);
            }

            $cutoffHours = (float) config('payment.refund_cutoff_hours', 0);
            if (now()->greaterThanOrEqualTo($lockedBooking->showtime->starts_at->subHours($cutoffHours))) {
                throw ValidationException::withMessages([
                    'booking' => 'Đã quá thời hạn hủy vé theo chính sách (trước giờ chiếu ' . $cutoffHours . ' giờ).',
                ]);
            }

            $hasUsedTicket = $lockedBooking->ticket_used_at !== null
                || (int) $lockedBooking->checkin_count > 0
                || $lockedBooking->bookingSeats()->where('ticket_status', 'used')->exists();
            if ($hasUsedTicket) {
                throw ValidationException::withMessages([
                    'booking' => 'Vé đã check-in, không thể hủy hoặc hoàn tiền.',
                ]);
            }

            $concessionCollected = ConcessionOrder::where('booking_id', $lockedBooking->id)
                ->where('fulfillment_status', 'completed')
                ->exists();
            if ($concessionCollected) {
                throw ValidationException::withMessages([
                    'booking' => 'Đơn bắp nước đi kèm đã được nhận, không thể hoàn tiền tự động.',
                ]);
            }

            $payment = Payment::where('booking_id', $lockedBooking->id)
                ->where('status', Payment::STATUS_SUCCEEDED)
                ->lockForUpdate()
                ->first();
            if (! $payment && $lockedBooking->payment_method === self::COUNTER_CASH) {
                // Vé bán tại quầy thu tiền mặt: không có giao dịch cổng, hoàn tiền mặt tại quầy.
                $this->settleCounterRefund($lockedBooking, $requester, $reason);

                return null;
            }
            if (! $payment) {
                throw ValidationException::withMessages([
                    'booking' => 'Không tìm thấy giao dịch thành công để hoàn tiền.',
                ]);
            }

            $activeRefund = PaymentRefund::where('payment_id', $payment->id)
                ->whereIn('status', [
                    PaymentRefund::STATUS_REQUESTED,
                    PaymentRefund::STATUS_PROCESSING,
                    PaymentRefund::STATUS_SUCCEEDED,
                ])
                ->exists();
            if ($activeRefund) {
                throw ValidationException::withMessages([
                    'booking' => 'Đơn này đã có yêu cầu hoàn tiền, không thể hoàn lần hai.',
                ]);
            }

            $refund = PaymentRefund::create([
                'payment_id' => $payment->id,
                'booking_id' => $lockedBooking->id,
                'amount' => $payment->amount,
                'status' => PaymentRefund::STATUS_REQUESTED,
                'idempotency_key' => (string) Str::uuid(),
                'reason' => $reason,
                'requested_by' => $requester->id,
                'requested_at' => now(),
            ]);

            $result = $this->payments->gateway($payment->gateway)->refund($payment, $refund);

            if (! $result['signature_valid'] || $result['status'] !== PaymentRefund::STATUS_SUCCEEDED) {
                $refund->update([
                    'status' => PaymentRefund::STATUS_FAILED,
                    'gateway_response' => $result['raw'],
                    'processed_at' => now(),
                ]);

                return $refund;
            }

            $refund->update([
                'status' => PaymentRefund::STATUS_SUCCEEDED,
                'gateway_refund_id' => $result['gateway_refund_id'],
                'gateway_response' => $result['raw'],
                'processed_at' => now(),
            ]);
            $payment->update([
                'status' => Payment::STATUS_REFUNDED,
                'refunded_at' => now(),
            ]);
            $this->releaser->releaseLocked($lockedBooking, [
                'payment_status' => 'refunded',
                'cancelled_at' => now(),
                'cancelled_by' => $requester->id,
                'cancel_reason' => $reason,
            ], 'Đơn vé đã được hoàn tiền.', $requester->id);
            $this->cancelPaidConcessions($lockedBooking, $requester, $reason);
            $this->loyalty->revokeForBooking($lockedBooking);

            return $refund;
        });
    }



    private function settleCounterRefund(Booking $lockedBooking, User $requester, ?string $reason): void
    {
        $this->releaser->releaseLocked($lockedBooking, [
            'payment_status' => 'refunded',
            'cancelled_at' => now(),
            'cancelled_by' => $requester->id,
            'cancel_reason' => $reason,
        ], 'Đơn vé đã được hoàn tiền.', $requester->id);
        $this->cancelPaidConcessions($lockedBooking, $requester, $reason);
        $this->loyalty->revokeForBooking($lockedBooking);

        AdminActivityLog::create([
            'actor_id' => $requester->id,
            'action' => 'booking.counter_cash_refund',
            'subject_type' => 'Booking',
            'subject_id' => (string) $lockedBooking->id,
            'http_method' => 'POST',
            'response_status' => 200,
        ]);
    }

    /** Đơn bắp nước đã trả cùng vé được hoàn cùng giao dịch, nên hủy theo. */
    private function cancelPaidConcessions(Booking $booking, User $requester, ?string $reason): void
    {
        ConcessionOrder::where('booking_id', $booking->id)
            ->where('status', 'paid')
            ->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_by' => $requester->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason ?: 'Đơn vé đã được hoàn tiền.',
            ]);
    }
}
