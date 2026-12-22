<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use Illuminate\Support\Facades\DB;

/**
 * Nơi duy nhất trả ghế về trạng thái trống. Ghế chỉ thực sự được trả khi
 * booking_seats.released_at được đặt (unique index booking_seats_active_unique dựa
 * vào cột này), nên mọi luồng hủy / hết hạn / hoàn tiền phải đi qua đây.
 */
class BookingReleaser
{
    /**
     * Hết hạn giữ ghế cho một đơn đã khóa. Trả về false nếu đơn còn giao dịch
     * cổng thanh toán đang chờ (khi đó để lệnh đối soát xử lý).
     */
    public function expireLockedHold(Booking $locked): bool
    {
        if ($locked->status !== 'pending' || ! $locked->holdHasExpired()) {
            return false;
        }

        if ($this->hasPendingGatewayPayment($locked)) {
            return false;
        }

        $this->releaseLocked($locked, ['payment_status' => 'timeout'], 'Đơn vé đã hết thời gian giữ ghế.');

        return true;
    }

    /** Hủy hàng loạt các đơn giữ ghế đã hết hạn. */
    public function releaseExpiredHolds(): int
    {
        $this->expireAbandonedGatewayPayments();
        $this->expireStaleConcessionOrders();

        return DB::transaction(function () {
            $expiredIds = Booking::query()
                ->where('status', 'pending')
                ->where(function ($query) {
                    $query->whereNull('hold_expires_at')->orWhere('hold_expires_at', '<=', now());
                })
                ->whereDoesntHave('payments', fn ($query) => $query->where('status', Payment::STATUS_PENDING))
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            if ($expiredIds === []) {
                return 0;
            }

            Booking::whereIn('id', $expiredIds)->update([
                'status' => 'cancelled',
                'payment_status' => 'timeout',
                'ticket_status' => 'cancelled',
            ]);
            $this->releaseSeats($expiredIds);
            $this->cancelPendingConcessions($expiredIds, 'Đơn vé đã hết thời gian giữ ghế.');
            app(PromotionService::class)->releaseForBookings($expiredIds);

            return count($expiredIds);
        }, 3);
    }

    /**
     * Đơn đồ ăn mua riêng tạo quá 24 giờ mà chưa trả (và không có chuyển khoản đang chờ đối soát) thì tự hủy,
     * để danh sách chờ ở quầy không đầy đơn bỏ dở.
     */
    public function expireStaleConcessionOrders(): int
    {
        return ConcessionOrder::query()
            ->whereNull('booking_id')
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subHours(ConcessionOrder::PENDING_EXPIRE_HOURS))
            ->whereDoesntHave('payments', fn ($query) => $query->where('status', Payment::STATUS_PENDING))
            ->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => 'Đơn đồ ăn quá '.ConcessionOrder::PENDING_EXPIRE_HOURS.' giờ chưa thanh toán nên đã tự hủy.',
                'updated_at' => now(),
            ]);
    }

    /**
     * Chuyển một đơn đã khóa sang "cancelled", trả ghế và hủy đơn bắp nước chưa thanh toán.
     */
    public function releaseLocked(Booking $locked, array $attributes, string $concessionReason, ?int $actorId = null): void
    {
        $locked->update(array_merge([
            'status' => 'cancelled',
            'ticket_status' => 'cancelled',
        ], $attributes));

        $this->releaseSeats([$locked->id]);
        $this->cancelPendingConcessions([$locked->id], $concessionReason, $actorId);
        // Đơn đã hủy thì giao dịch đang chờ cũng đóng lại, để quầy không còn thấy nó trong mục
        // "Đang chờ tiền về". Nếu tiền vẫn về sau đó, PaymentService ghi vào sổ cần trả lại khách.
        $this->closePendingPayments(Payment::where('booking_id', $locked->id));
        // Đơn chưa thanh toán bị hủy / hết hạn: trả lại lượt dùng voucher.
        if ($locked->payment_status !== 'paid' && $locked->paid_at === null) {
            app(PromotionService::class)->releaseForBookings([$locked->id]);
        }
    }

    /** Đóng các giao dịch đang chờ của một đơn không còn nhận tiền. */
    public function closePendingPayments($paymentQuery): void
    {
        $paymentQuery->where('status', Payment::STATUS_PENDING)->update([
            'status' => Payment::STATUS_FAILED,
            'updated_at' => now(),
        ]);
    }

    /** @param array<int, int> $bookingIds */
    public function releaseSeats(array $bookingIds): void
    {
        BookingSeat::whereIn('booking_id', $bookingIds)
            ->whereNull('released_at')
            ->update([
                'ticket_status' => 'cancelled',
                'released_at' => now(),
            ]);
    }

    /** @param array<int, int> $bookingIds */
    public function cancelPendingConcessions(array $bookingIds, string $reason, ?int $actorId = null): void
    {
        ConcessionOrder::whereIn('booking_id', $bookingIds)
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
    }

    /**
     * Giao dịch cổng bị bỏ dở quá PAYMENT_PENDING_TIMEOUT_MINUTES mà đơn đã hết giờ giữ ghế:
     * đánh dấu hết hạn và trả ghế, kể cả khi máy không chạy scheduler (Laragon).
     * Lệnh payments:reconcile vẫn hỏi cổng trước khi tới mốc này; nếu sau đó cổng báo
     * thành công, PaymentService ghi nhận "late_success" để quản trị hoàn tiền.
     */
    public function expireAbandonedGatewayPayments(): int
    {
        $timeoutMinutes = max(5, (int) config('payment.pending_timeout_minutes', 30));
        $stale = Payment::query()
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('booking_id')
            ->where('created_at', '<=', now()->subMinutes($timeoutMinutes))
            ->whereHas('booking', fn ($booking) => $booking
                ->where('status', 'pending')
                ->where(fn ($query) => $query->whereNull('hold_expires_at')->orWhere('hold_expires_at', '<=', now())))
            ->limit(50)
            ->get();

        $payments = app(PaymentService::class);
        $count = 0;
        foreach ($stale as $payment) {
            $count += $payments->expireStale($payment) ? 1 : 0;
        }

        return $count;
    }

    public function hasPendingGatewayPayment(Booking $booking): bool
    {
        return Payment::where('booking_id', $booking->id)
            ->where('status', Payment::STATUS_PENDING)
            ->exists();
    }
}
