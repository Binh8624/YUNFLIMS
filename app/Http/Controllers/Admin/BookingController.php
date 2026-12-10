<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingCancellationService;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $cinemaIds = $request->user()->assignedCinemaIds();
        $bookings = Booking::query()
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->with(['user', 'seller', 'showtime.movie', 'showtime.room.cinema'])
            ->withCount('bookingSeats')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('payment_status'), fn ($query) => $query->where('payment_status', $request->input('payment_status')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->string('search')->toString());
                $query->where(function ($query) use ($search) {
                    $query->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.bookings.index', compact('bookings'));
    }

    public function show(Booking $booking)
    {
        $this->assertBookingScope($booking, request()->user());
        $booking->load([
            'user',
            'seller',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'canceller',
            'payments' => fn ($query) => $query->latest('id'),
            'emailLogs' => fn ($query) => $query->latest('id')->with('requester'),
        ]);

        return view('admin.bookings.show', compact('booking'));
    }

    public function cancel(Request $request, Booking $booking, BookingCancellationService $cancellation)
    {
        $this->assertBookingScope($booking, $request->user());

        $data = $request->validate([
            'reason' => [$booking->isPaid() ? 'required' : 'nullable', 'string', 'max:500'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do hủy để hoàn tiền cho đơn đã thanh toán.',
        ]);

        $outcome = $cancellation->cancel($booking, $request->user(), $data['reason'] ?? 'Hủy bởi quản trị viên.');

        return redirect()->route('admin.bookings.show', $booking)->with(
            'success',
            $outcome === BookingCancellationService::OUTCOME_REFUNDED
                ? 'Đã hủy vé và hoàn tiền cho khách.'
                : 'Đơn đặt vé đã được hủy.'
        );
    }

    private function assertBookingScope(Booking $booking, $user): void
    {
        $booking->loadMissing('showtime.room');
        abort_unless(
            $booking->showtime?->room?->cinema_id
                && $user->canAccessCinema((int) $booking->showtime->room->cinema_id),
            403,
            'Booking không thuộc rạp được phân công.'
        );
    }
}
