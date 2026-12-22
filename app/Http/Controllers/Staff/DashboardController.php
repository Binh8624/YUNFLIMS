<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Showtime;
use App\Models\StaffShift;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $cinemas = $user->assignedCinemas()->orderBy('name')->get();
        $cinemaIds = $user->assignedCinemaIds();
        $todayShowtimes = Showtime::query()
            ->where('status', 'scheduled')
            // Gồm cả suất chiếu từ tối qua còn đang chiếu sau nửa đêm (suất công chiếu 23:00 - 02:00).
            ->where(fn ($query) => $query->whereDate('starts_at', today())
                ->orWhere(fn ($running) => $running->where('starts_at', '<', today())->where('ends_at', '>', now())))
            ->whereHas('room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->count();
        $todaySales = Booking::query()
            ->where('payment_status', 'paid')
            ->whereDate('paid_at', today())
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->when(
                ! $user->hasPermission('manage_reports'),
                fn ($query) => $query->where('sold_by', $user->id)
            )
            ->count();
        $openFoodOrders = $user->hasPermission('manage_concessions')
            ? ConcessionOrder::query()
                ->whereIn('cinema_id', $cinemaIds)
                ->where('status', 'paid')
                ->whereIn('fulfillment_status', ['pending', 'preparing', 'ready'])
                ->count()
            : 0;

        // Các suất đang chiếu (kể cả suất bắt đầu từ tối qua) và sắp chiếu trong ngày,
        // kèm số ghế đã có người để nhân viên biết suất nào đông.
        $upcomingShowtimes = Showtime::query()
            ->where('status', 'scheduled')
            ->where('ends_at', '>', now())
            ->where('starts_at', '<=', today()->endOfDay())
            ->whereHas('room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->with(['movie', 'format', 'room.cinema', 'room.format'])
            ->with(['room' => fn ($room) => $room->withCount([
                'seats as active_seats_count' => fn ($seats) => $seats->where('is_active', true),
            ])])
            ->withCount([
                'bookingSeats as occupied_seats_count' => fn ($seats) => $seats->whereHas(
                    'booking',
                    fn ($booking) => $booking->occupyingSeats()
                ),
            ])
            ->orderBy('starts_at')
            ->limit(6)
            ->get();
        $openShift = $user->can('handle-cash')
            ? StaffShift::query()->with('cinema')->where('user_id', $user->id)->whereNull('closed_at')->latest('opened_at')->first()
            : null;

        return view('staff.dashboard', compact(
            'cinemas',
            'todayShowtimes',
            'todaySales',
            'openFoodOrders',
            'upcomingShowtimes',
            'openShift'
        ));
    }
}
