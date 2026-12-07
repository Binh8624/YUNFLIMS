<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Showtime;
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
            ->whereDate('starts_at', today())
            ->whereHas('room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->count();
        $todaySales = Booking::query()
            ->where('payment_status', 'paid')
            ->whereDate('paid_at', today())
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->when(
                ! $user->hasPermission('manage_reports') || $user->role === \App\Models\User::ROLE_TICKET_SELLER,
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

        return view('staff.dashboard', compact('cinemas', 'todayShowtimes', 'todaySales', 'openFoodOrders'));
    }
}
