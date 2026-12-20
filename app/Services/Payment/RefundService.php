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
use App\Services\Promotion\PromotionService;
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

            // Khách tự hủy: theo hạn PAYMENT_REFUND_CUTOFF_HOURS. Quầy/quản trị xử lý ngoại lệ
            // (ví dụ suất chiếu gặp sự cố) nên không bị giới hạn thời gian, chỉ cần vé chưa soát.
            $selfService = (int) $lockedBooking->user_id === (int) $requester->id;
            if ($selfService && now()->greaterThanOrEqualTo($lockedBooking->customerRefundDeadline())) {
                $cutoffHours = (float) config('payment.refund_cutoff_hours', 2);
                throw ValidationException::withMessages([
                    'booking' => 'Đã quá thời hạn tự hủy vé (trước giờ chiếu ' . rtrim(rtrim(number_format($cutoffHours, 1, ',', ''), '0'), ',') . ' giờ). Vui lòng liên hệ quầy vé.',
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

            if ($selfService && $payment->gateway === BankTransferGateway::NAME) {
                // Rạp không biết tài khoản của khách để chuyển trả: khách liên hệ quầy để được hoàn tiền.
                throw ValidationException::withMessages([
                    'booking' => 'Vé đã trả bằng chuyển khoản ngân hàng nên không tự hoàn tiền được. Vui lòng liên hệ quầy vé để rạp chuyển trả tiền cho bạn.',
                ]);
            }

            $activeRefund = PaymentRefund::where('payment_id', $payment->id)
                ->whereIn('status', [
                    PaymentRefund::STATUS_REQUESTED,
                    PaymentRefund::STATUS_PROCESSING,
                    PaymentRefund::STATUS_SUCCEEDED,
                    PaymentRefund::STATUS_AWAITING_TRANSFER,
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

            if (! $result['signature_valid'] || ! in_array($result['status'], PaymentRefund::SETTLED_STATUSES, true)) {
                $refund->update([
                    'status' => PaymentRefund::STATUS_FAILED,
                    'gateway_response' => $result['raw'],
                    'processed_at' => now(),
                ]);

                return $refund;
            }

            $awaitingTransfer = $result['status'] === PaymentRefund::STATUS_AWAITING_TRANSFER;
            $refund->update([
                'status' => $result['status'],
                'gateway_refund_id' => $result['gateway_refund_id'],
                'gateway_response' => $result['raw'],
                // Chuyển khoản: chỉ chốt thời điểm khi nhân viên xác nhận đã chuyển trả.
                'processed_at' => $awaitingTransfer ? null : now(),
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
            app(PromotionService::class)->returnUsageForRefundedBookings([$lockedBooking->id]);

            return $refund;
        });
    }



    /** Nhân viên xác nhận đã chuyển khoản trả tiền cho khách. */
    public function markTransferred(PaymentRefund $refund, User $staff, string $note): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $staff, $note) {
            $locked = PaymentRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isAwaitingTransfer()) {
                throw ValidationException::withMessages([
                    'refund' => 'Khoản này đã được xác nhận chuyển trả trước đó.',
                ]);
            }

            Payment::whereKey($locked->payment_id)
                ->where('status', Payment::STATUS_SUCCEEDED)
                ->update(['status' => Payment::STATUS_REFUNDED, 'refunded_at' => now()]);
            $locked->update([
                'status' => PaymentRefund::STATUS_SUCCEEDED,
                'processed_at' => now(),
                'gateway_response' => array_merge($locked->gateway_response ?? [], [
                    'transferred_by' => $staff->id,
                    'transferred_at' => now()->toIso8601String(),
                    'transfer_note' => $note,
                ]),
            ]);

            AdminActivityLog::create([
                'actor_id' => $staff->id,
                'action' => 'refund.transferred',
                'subject_type' => 'PaymentRefund',
                'subject_id' => (string) $locked->id,
                'http_method' => 'POST',
                'response_status' => 200,
                'after' => ['note' => $note, 'amount' => (float) $locked->amount],
            ]);

            return $locked;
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
        app(PromotionService::class)->returnUsageForRefundedBookings([$lockedBooking->id]);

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
