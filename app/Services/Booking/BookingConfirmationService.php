<?php

namespace App\Services\Booking;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Services\LoyaltyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Xác nhận một đơn đã thanh toán: dùng chung cho thanh toán mô phỏng và
 * callback từ cổng thanh toán, để mọi luồng có cùng kết quả.
 */
class BookingConfirmationService
{
    public function __construct(private LoyaltyService $loyalty) {}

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

        $bookingId = $booking->id;
        DB::afterCommit(fn () => $this->sendConfirmationMail($bookingId));
    }

    public function sendConfirmationMail(int $bookingId): void
    {
        $booking = Booking::with([
            'user',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'concessionOrders' => fn ($query) => $query->where('status', 'paid')->with('items'),
        ])->find($bookingId);

        if (! $booking?->user?->email) {
            return;
        }

        // Lỗi gửi mail không được làm hỏng luồng thanh toán đã ghi nhận thành công.
        try {
            Mail::to($booking->user->email)->queue(new BookingConfirmedMail($booking));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
