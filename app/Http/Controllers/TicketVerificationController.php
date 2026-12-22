<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingSeat;
use Illuminate\Http\Request;

class TicketVerificationController extends Controller
{
    public function show(string $bookingCode)
    {
        $ticket = BookingSeat::query()
            ->where('ticket_code', $bookingCode)
            ->with([
                'seat',
                'booking.showtime.movie',
                'booking.showtime.room.cinema',
                'booking.bookingSeats.seat',
            ])
            ->first();

        if ($ticket) {
            $booking = $ticket->booking;
        } else {
            $booking = Booking::with([
                'showtime.movie',
                'showtime.room.cinema',
                'bookingSeats.seat',
            ])->where('booking_code', $bookingCode)
                ->where('status', 'confirmed')
                ->where('payment_status', 'paid')
                ->firstOrFail();
        }

        abort_unless(
            $booking->status === 'confirmed' && $booking->payment_status === 'paid',
            404
        );

        if ($ticket && $ticket->ticket_status === 'cancelled') {
            abort(410, 'Vé đã bị hủy.');
        }
        if (! $ticket && ($booking->ticket_status ?? 'available') === 'used') {
            abort(410, 'Vé đã được quét và sử dụng.');
        }

        // Ai có mã cũng mở được trang này (quét bằng điện thoại), nên chỉ chủ đơn và nhân viên
        // mới thấy số ghế, giá vé.
        $viewer = auth()->user();
        $canSeeDetails = $viewer !== null
            && ($viewer->id === $booking->user_id || $viewer->hasPermission('check_tickets'));

        return view('tickets.verify', compact('booking', 'ticket', 'canSeeDetails'));
    }

    /**
     * Đường soát vé cũ bằng mã đơn: không còn cho vào phòng theo cả nhóm.
     * Ở cửa chỉ nhận vé giấy từng ghế (máy soát vé), mã đơn phải ra quầy in vé.
     */
    public function checkIn(string $bookingCode, Request $request)
    {
        return redirect()->route('staff.scanner')
            ->withErrors(['ticket' => 'Ở cửa phòng chiếu chỉ quét vé giấy của từng ghế. Mã đơn: mời khách ra quầy in vé.']);
    }
}
