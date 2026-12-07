<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Showtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,confirmed,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid,timeout,cancelled,refunded'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $cinemaIds = $request->user()->assignedCinemaIds();
        $bookings = Booking::query()
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->with(['user', 'seller', 'showtime.movie', 'showtime.room.cinema'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['payment_status']), fn ($query) => $query->where(
                'payment_status',
                $filters['payment_status']
            ))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($nested) use ($search) {
                    $nested->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('staff.bookings.index', compact('bookings', 'filters'));
    }

    public function show(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        $booking->load([
            'user',
            'seller',
            'checker',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'bookingSeats.checker',
            'concessionOrders.items',
        ]);

        return view('staff.bookings.show', compact('booking'));
    }

    public function cancel(Booking $booking, Request $request)
    {
        DB::transaction(function () use ($booking, $request) {
            $candidate = Booking::query()->whereKey($booking->id)->firstOrFail();
            $this->assertBookingScope($candidate, $request->user());
            Showtime::query()->whereKey($candidate->showtime_id)->lockForUpdate()->firstOrFail();
            $lockedBooking = Booking::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== 'pending' || $lockedBooking->payment_status !== 'pending') {
                throw ValidationException::withMessages([
                    'booking' => 'Chỉ được hủy booking chưa thanh toán. Đơn đã thanh toán cần quy trình hoàn tiền được phê duyệt.',
                ]);
            }

            $lockedBooking->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'ticket_status' => 'cancelled',
            ]);
            $lockedBooking->bookingSeats()->update(['ticket_status' => 'cancelled']);
            ConcessionOrder::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'fulfillment_status' => 'cancelled',
                    'cancelled_by' => $request->user()->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'Booking bị hủy bởi nhân viên.',
                ]);
            AdminActivityLog::create([
                'actor_id' => $request->user()->id,
                'action' => 'staff.bookings.cancel',
                'subject_type' => 'Booking',
                'subject_id' => (string) $lockedBooking->id,
                'http_method' => 'POST',
                'response_status' => 200,
            ]);
        });

        return redirect()->route('staff.bookings.show', [$booking, ...$request->query()])
            ->with('success', 'Đã hủy booking chưa thanh toán và giải phóng ghế đang giữ.');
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
