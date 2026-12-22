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
     * Hoàn tiền một đơn đã thanh toán.
     * - Trả qua cổng (VNPay, MoMo...): gọi cổng hoàn tiền ngay.
     * - Trả tiền mặt tại quầy hoặc chuyển khoản ngân hàng: hủy vé ngay và ghi khoản "cần trả lại khách"
     *   (trạng thái requested) để quầy trả tay rồi bấm "Đã trả cho khách".
     */
    /**
     * @param  bool  $incident  Suất chiếu gặp sự cố (do quầy/quản trị xác nhận): hoàn cả vé đã soát và đồ ăn đã nhận.
     */
    public function request(Booking $booking, User $requester, ?string $reason = null, bool $incident = false): PaymentRefund
    {
        return DB::transaction(function () use ($booking, $requester, $reason, $incident) {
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
            if ($incident && ($selfService || ! $lockedBooking->showtime?->isWithinIncidentWindow())) {
                throw ValidationException::withMessages([
                    'booking' => 'Chỉ hoàn tiền sự cố cho suất đang chiếu hoặc vừa chiếu xong, do quầy hoặc quản lý thực hiện.',
                ]);
            }
            if ($selfService && now()->greaterThanOrEqualTo($lockedBooking->customerRefundDeadline())) {
                $cutoffHours = (float) config('payment.refund_cutoff_hours', 2);
                throw ValidationException::withMessages([
                    'booking' => 'Đã quá thời hạn tự hủy vé (trước giờ chiếu ' . rtrim(rtrim(number_format($cutoffHours, 1, ',', ''), '0'), ',') . ' giờ). Vui lòng liên hệ quầy vé.',
                ]);
            }

            $hasUsedTicket = $lockedBooking->ticket_used_at !== null
                || (int) $lockedBooking->checkin_count > 0
                || $lockedBooking->bookingSeats()->where('ticket_status', 'used')->exists();
            if ($hasUsedTicket && ! $incident) {
                throw ValidationException::withMessages([
                    'booking' => 'Khách đã soát vé vào phòng nên không hủy được theo cách thông thường. Nếu suất chiếu gặp sự cố, hãy dùng "Hủy suất vì sự cố" để hoàn tiền.',
                ]);
            }

            $concessionCollected = ConcessionOrder::where('booking_id', $lockedBooking->id)
                ->where('fulfillment_status', 'completed')
                ->exists();
            if ($concessionCollected && ! $incident) {
                throw ValidationException::withMessages([
                    'booking' => 'Đơn bắp nước đi kèm đã được nhận, không thể hoàn tiền tự động.',
                ]);
            }

            $payment = Payment::where('booking_id', $lockedBooking->id)
                ->where('status', Payment::STATUS_SUCCEEDED)
                ->lockForUpdate()
                ->first();
            if (! $payment && $lockedBooking->payment_method === self::COUNTER_CASH) {
                // Vé bán tại quầy thu tiền mặt: quầy trả tiền mặt cho khách (ghi vào ca của người trả).
                return $this->settleManualRefund($lockedBooking, $requester, $reason, PaymentRefund::METHOD_CASH, null);
            }
            if (! $payment && $lockedBooking->payment_method === 'free') {
                // Đơn 0 đ: trả ghế, trả lượt dùng mã giảm giá; chỉ tiền thu thêm tại quầy (nếu có) được trả tiền mặt.
                return $this->settleManualRefund($lockedBooking, $requester, $reason, PaymentRefund::METHOD_CASH, null);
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
                ])
                ->exists();
            if ($activeRefund) {
                throw ValidationException::withMessages([
                    'booking' => 'Đơn này đã có yêu cầu hoàn tiền, không thể hoàn lần hai.',
                ]);
            }

            if ($payment->gateway === BankTransferGateway::NAME) {
                // Rạp tự chuyển khoản trả khách: hủy vé ngay, khoản tiền vào danh sách "cần trả lại khách".
                return $this->settleManualRefund($lockedBooking, $requester, $reason, PaymentRefund::METHOD_BANK_TRANSFER, $payment);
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
            app(PromotionService::class)->returnUsageForRefundedBookings([$lockedBooking->id]);

            return $refund;
        });
    }



    private function settleManualRefund(Booking $lockedBooking, User $requester, ?string $reason, string $method, ?Payment $payment): PaymentRefund
    {
        $manual = app(ManualRefunds::class);
        $collectedExtra = (float) $lockedBooking->bookingSeats()->whereNotNull('proof_extra_collected_at')->sum('proof_extra_amount');
        $amount = ($payment ? (float) $payment->amount : $lockedBooking->grandTotal()) + $collectedExtra;
        $refund = $manual->requestPayout([
            'booking_id' => $lockedBooking->id,
            'cinema_id' => $manual->cinemaIdForBooking($lockedBooking),
        ], $amount, $method, $payment, $requester, $reason);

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
            'action' => 'booking.manual_refund_requested',
            'subject_type' => 'Booking',
            'subject_id' => (string) $lockedBooking->id,
            'http_method' => 'POST',
            'response_status' => 200,
        ]);

        return $refund;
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
