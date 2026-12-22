<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        return view('tickets.verify', compact('booking', 'ticket'));
    }

    public function checkIn(string $bookingCode, Request $request)
    {
        $result = DB::transaction(function () use ($bookingCode, $request) {
            $lockedBooking = Booking::where('booking_code', $bookingCode)
                ->lockForUpdate()
                ->first();

            if (! $lockedBooking) {
                abort(404);
            }

            $lockedBooking->load('showtime.room');
            abort_unless(
                $request->user()->canAccessCinema((int) $lockedBooking->showtime->room->cinema_id),
                403,
                'Vé không thuộc rạp được phân công.'
            );

            if ($lockedBooking->status === 'cancelled' || $lockedBooking->ticket_status === 'cancelled') {
                return ['error' => 'Đơn đặt vé này đã bị hủy.'];
            }
            if ($lockedBooking->status !== 'confirmed' || $lockedBooking->payment_status !== 'paid') {
                return ['error' => 'Vé chưa được thanh toán hoặc xác nhận.'];
            }
            if (! $lockedBooking->tickets_printed_at) {
                return ['error' => 'Đơn chưa in vé giấy. Mời khách ra quầy vé để in vé (mỗi ghế một vé) rồi mới vào phòng chiếu.'];
            }
            if ($lockedBooking->showtime->ends_at->lte(now())) {
                return ['error' => 'Vé đã hết hạn vì suất chiếu đã kết thúc.'];
            }
            if ($message = $lockedBooking->showtime->checkinNotOpenMessage()) {
                return ['error' => $message];
            }

            $tickets = BookingSeat::query()
                ->where('booking_id', $lockedBooking->id)
                ->lockForUpdate()
                ->get();
            if ($tickets->isEmpty()) {
                return ['error' => 'Đơn không có vé ghế hợp lệ.'];
            }
            $usedCount = $tickets->where('ticket_status', 'used')->count();
            if ($usedCount === $tickets->count()) {
                return ['already_used' => true];
            }
            if ($usedCount > 0) {
                return ['error' => 'Một phần vé đã được quét. Vui lòng quét mã QR riêng của từng ghế còn lại.'];
            }

            $usedAt = now();
            BookingSeat::query()
                ->where('booking_id', $lockedBooking->id)
                ->update([
                    'ticket_status' => 'used',
                    'ticket_used_at' => $usedAt,
                    'checked_in_by' => $request->user()->id,
                ]);
            $lockedBooking->update([
                'ticket_status' => 'used',
                'ticket_used_at' => $usedAt,
                'checked_in_by' => $request->user()->id,
                'checkin_count' => ($lockedBooking->checkin_count ?? 0) + $tickets->count(),
            ]);
            AdminActivityLog::create([
                'actor_id' => $request->user()->id,
                'action' => 'staff.scan.ticket',
                'subject_type' => 'Booking',
                'subject_id' => (string) $lockedBooking->id,
                'http_method' => 'POST',
                'response_status' => 200,
            ]);

            return ['already_used' => false];
        });

        if (isset($result['error'])) {
            return redirect()->route('staff.scanner')
                ->withErrors(['ticket' => $result['error']]);
        }

        if ($result['already_used']) {
            return redirect()->route('staff.scanner')
                ->withErrors(['ticket' => 'Vé này đã được quét trước đó.']);
        }

        return redirect()->route('staff.scanner')
            ->with('success', 'Vé đã được xác nhận thành công.');
    }
}
