<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Booking\MovieSaleStatus;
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

        // Chuỗi 7 ngày gần nhất cho biểu đồ nhỏ trong các ô số liệu.
        $sparkStart = $today->copy()->subDays(6);
        $sparkDays = collect(CarbonPeriod::create($sparkStart, $today))->map(fn ($day) => $day->toDateString());
        $scopeRooms = fn ($room) => $room
            ->whereIn('cinema_id', $assignedCinemaIds)
            ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId));
        $fillDays = fn ($rows) => $sparkDays->map(fn ($day) => (float) ($rows[$day] ?? 0))->all();
        $sparkReport = new BusinessReport($sparkStart, $todayEnd, $scopeIds, $cinemaId ? (int) $cinemaId : null);
        $sparklines = [
            'labels' => $sparkDays->map(fn ($day) => Carbon::parse($day)->format('d/m'))->all(),
            'revenue' => $sparkReport->trend('day')->pluck('net')->map(fn ($value) => (float) $value)->all(),
            'tickets' => $fillDays(\App\Models\BookingSeat::query()
                ->join('bookings', 'bookings.id', '=', 'booking_seats.booking_id')
                ->where('bookings.payment_status', 'paid')
                ->whereBetween('bookings.paid_at', [$sparkStart, $todayEnd])
                ->whereHas('booking.showtime.room', $scopeRooms)
                ->selectRaw('DATE(bookings.paid_at) AS d, COUNT(*) AS c')
                ->groupByRaw('DATE(bookings.paid_at)')
                ->pluck('c', 'd')),
            'bookings' => $fillDays(Booking::query()
                ->whereBetween('created_at', [$sparkStart, $todayEnd])
                ->whereHas('showtime.room', $scopeRooms)
                ->selectRaw('DATE(created_at) AS d, COUNT(*) AS c')
                ->groupByRaw('DATE(created_at)')
                ->pluck('c', 'd')),
            'showtimes' => $fillDays(Showtime::query()
                ->where('status', 'scheduled')
                ->whereBetween('starts_at', [$sparkStart, $todayEnd])
                ->whereHas('room', $scopeRooms)
                ->selectRaw('DATE(starts_at) AS d, COUNT(*) AS c')
                ->groupByRaw('DATE(starts_at)')
                ->pluck('c', 'd')),
        ];

        // Chỉ xét đơn 30 ngày gần nhất (đi theo chỉ mục ngày tạo): với hàng trăm nghìn đơn cũ,
        // lọc theo rạp rồi sắp xếp trên cả bảng làm trang tổng quan mất vài giây.
        $recentBookings = Booking::query()
            ->where('created_at', '>=', now()->subDays(30))
            ->whereIn('showtime_id', \App\Models\Showtime::query()
                ->select('showtimes.id')
                ->whereIn('room_id', Room::query()
                    ->select('rooms.id')
                    ->whereIn('cinema_id', $assignedCinemaIds)
                    ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId))))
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
        // Phim để "Đang chiếu" nhưng khách không đặt được vì chưa xếp suất nào.
        $moviesWithoutShowtimes = $user->can('manage-cinema')
            ? Movie::query()
                ->where('status', 'now_showing')
                ->whereNotIn('id', MovieSaleStatus::nextShowtimes()->keys())
                ->orderBy('title')
                ->pluck('title')
            : collect();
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
            'moviesWithoutShowtimes',
            'cinemas',
            'revenueTrend',
            'maxDailyRevenue',
            'period',
            'rangeStart',
            'rangeEnd',
            'cinemaId',
            'hourlyTickets',
            'topMovies',
            'roomOccupancy',
            'sparklines'
        ) + [
            // Chỉ super admin (quản lý người dùng/hệ thống) thấy tình trạng vận hành.
            'health' => $user->hasPermission('manage_users') ? app(SystemHealth::class)->checks() : null,
        ]);
    }
}
