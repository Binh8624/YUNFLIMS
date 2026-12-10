<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Services\LoyaltyService;
use App\Services\Mail\ConfirmationMailer;

/**
 * Xác nhận một đơn đã thanh toán: dùng chung cho thanh toán mô phỏng và
 * callback từ cổng thanh toán, để mọi luồng có cùng kết quả.
 */
class BookingConfirmationService
{
    public function __construct(
        private LoyaltyService $loyalty,
        private ConfirmationMailer $mailer,
    ) {}

    /**
     * $booking phải đã được khóa (lockForUpdate) trong transaction hiện tại.
     */
    public function confirmPaid(Booking $booking, string $paymentMethod, string $paymentReference): void
    {
        $booking->update([
            'payment_method' => $paymentMethod,
            'payment_reference' => $paymentReference,
            'payment_status' => 'paid',
            'paid_at' => now(),
            'status' => 'confirmed',
            'ticket_status' => 'available',
        ]);

        ConcessionOrder::query()
            ->where('booking_id', $booking->id)
            ->where('status', 'pending')
            ->lockForUpdate()
            ->get()
            ->each(fn (ConcessionOrder $order) => $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => 'booking',
            ]));

        $this->loyalty->awardForBooking($booking);

        $this->mailer->queueBookingConfirmation($booking);
    }
}
