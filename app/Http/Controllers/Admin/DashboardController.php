<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Reports\BusinessReport;
use App\Support\SystemHealth;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $assignedCinemaIds = $user->assignedCinemaIds();
        $filters = $request->validate([
            'period' => ['nullable', 'in:today,7d,30d,month,custom'],
            'from' => ['nullable', 'date', 'required_if:period,custom'],
            'to' => ['nullable', 'date', 'required_if:period,custom', 'after_or_equal:from'],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
        ]);
        if (
            isset($filters['cinema_id'])
            && ! $user->canAccessCinema((int) $filters['cinema_id'])
        ) {
            abort(403, 'Bạn không được xem dữ liệu của rạp này.');
        }
        $period = $filters['period'] ?? '7d';
        $today = now()->startOfDay();
        $rangeEnd = now()->endOfDay();
        $rangeStart = match ($period) {
            'today' => $today->copy(),
            '30d' => $today->copy()->subDays(29),
            'month' => $today->copy()->startOfMonth(),
            'custom' => Carbon::parse($filters['from'])->startOfDay(),
            default => $today->copy()->subDays(6),
        };

        if ($period === 'custom') {
            $rangeEnd = Carbon::parse($filters['to'])->endOfDay();
            if ($rangeStart->diffInDays($rangeEnd) > 92) {
                throw ValidationException::withMessages([
                    'to' => 'Khoảng thời gian báo cáo không được vượt quá 93 ngày.',
                ]);
            }
        }

        $cinemaId = $filters['cinema_id'] ?? null;

        // Doanh thu thực thu (vé + đồ ăn − giảm giá) theo ngày, từ dữ liệu thật.
        $scopeIds = $assignedCinemaIds->map(fn ($id) => (int) $id);
        $periodReport = new BusinessReport($rangeStart, $rangeEnd, $scopeIds, $cinemaId ? (int) $cinemaId : null);
        $revenueTrend = $periodReport->trend('day')->map(fn ($bucket) => [
            'date' => $bucket['start'],
            'amount' => $bucket['net'],
        ]);
        $maxDailyRevenue = max(1, (float) $revenueTrend->max('amount'));

        $todayStart = $today->copy();
        $todayEnd = $today->copy()->endOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $todaySummary = (new BusinessReport($todayStart, $todayEnd, $scopeIds, $cinemaId ? (int) $cinemaId : null))->summary();
        $revenueToday = $todaySummary['net_revenue'];
        $revenueMonth = (new BusinessReport($monthStart, $todayEnd, $scopeIds, $cinemaId ? (int) $cinemaId : null))->summary()['net_revenue'];
        $attention = $periodReport->attention();
        $ticketsToday = \App\Models\BookingSeat::query()
            ->whereHas('booking', fn ($query) => $query
                ->where('payment_status', 'paid')
                ->whereNotNull('paid_at')
                ->whereBetween('paid_at', [$todayStart, $todayEnd])
                ->whereHas('showtime.room', fn ($room) => $room
                    ->whereIn('cinema_id', $assignedCinemaIds)
                    ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId))))
            ->count();

        $todayShowtimes = Showtime::query()
            ->where('status', 'scheduled')
            ->whereBetween('starts_at', [$todayStart, $todayEnd])
            ->whereHas('room', fn ($query) => $query
                ->where('is_active', true)
                ->whereIn('cinema_id', $assignedCinemaIds)
                ->whereHas('cinema', fn ($cinema) => $cinema->where('is_active', true)))
            ->when($cinemaId, fn ($query) => $query->whereHas(
                'room',
                fn ($room) => $room->where('cinema_id', $cinemaId)
            ))
            ->with(['movie', 'room.cinema'])
            ->with(['room' => fn ($query) => $query->withCount([
                'seats as active_seats_count' => fn ($seats) => $seats->where('is_active', true),
            ])])
            ->withCount([
                'bookingSeats as occupied_seats_count' => fn ($query) => $query->whereHas(
                    'booking',
                    fn ($booking) => $booking->where(function ($booking) {
                        $booking->where(function ($paid) {
                            $paid->where('status', 'confirmed')
                                ->where('payment_status', 'paid');
                        })->orWhere(function ($held) {
                            $held->where('status', 'pending')
                                ->where('payment_status', 'pending')
                                ->where('hold_expires_at', '>', now());
                        });
                    })
                ),
            ])
            ->orderBy('starts_at')
            ->get();

        $seatCapacityToday = $todayShowtimes->sum(fn ($showtime) => $showtime->room?->active_seats_count ?? 0);
        $occupiedSeatsToday = $todayShowtimes->sum('occupied_seats_count');
        $stats = [
            'revenue_today' => (float) $revenueToday,
            'revenue_month' => (float) $revenueMonth,
            'tickets_today' => $ticketsToday,
            'bookings_today' => Booking::whereBetween('created_at', [$todayStart, $todayEnd])
                ->whereHas('showtime.room', fn ($room) => $room
                    ->whereIn('cinema_id', $assignedCinemaIds)
                    ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId)))
                ->count(),
            'movies_now_showing' => Movie::where('status', 'now_showing')->count(),
            'showtimes_today' => $todayShowtimes->count(),
            'customers' => User::where('role', 'customer')
                ->whereHas('bookings.showtime.room', fn ($room) => $room
                    ->whereIn('cinema_id', $assignedCinemaIds)
                    ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId)))
                ->count(),
            'occupancy' => $seatCapacityToday > 0
                ? min(100, round($occupiedSeatsToday / $seatCapacityToday * 100, 1))
                : 0,
            'period_revenue' => $periodReport->summary()['net_revenue'],
            'food_today' => $todaySummary['food_revenue'],
            'pending_payments' => $attention['pending_count'],
            'late_success' => $attention['late_success_count'],
        ];

        $recentBookings = Booking::whereHas('showtime.room', fn ($room) => $room
                ->whereIn('cinema_id', $assignedCinemaIds)
                ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId)))
            ->with(['user', 'seller', 'showtime.movie', 'showtime.room.cinema'])
            ->latest()
            ->limit(8)
            ->get();

        $upcomingShowtimes = $todayShowtimes
            ->filter(fn ($showtime) => $showtime->starts_at->isFuture())
            ->take(6);
        $roomsWithoutSeats = Room::where('is_active', true)
            ->whereIn('cinema_id', $assignedCinemaIds)
            ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId))
            ->whereDoesntHave('seats')
            ->count();
        $cinemas = $user->assignedCinemas()->orderBy('name')->get();

        // Biểu đồ phân tích trong kỳ đang chọn.
        $hourlyTickets = $periodReport->ticketsByHour();
        $topMovies = $periodReport->topMovies(5);
        $roomOccupancy = $periodReport->occupancyByRoom()->sortByDesc('occupancy')->take(6)->values();

        return view('admin.dashboard', compact(
            'stats',
            'recentBookings',
            'upcomingShowtimes',
            'roomsWithoutSeats',
            'cinemas',
            'revenueTrend',
            'maxDailyRevenue',
            'period',
            'rangeStart',
            'rangeEnd',
            'cinemaId',
            'hourlyTickets',
            'topMovies',
            'roomOccupancy'
        ) + [
            // Chỉ super admin (quản lý người dùng/hệ thống) thấy tình trạng vận hành.
            'health' => $user->hasPermission('manage_users') ? app(SystemHealth::class)->checks() : null,
        ]);
    }
}
