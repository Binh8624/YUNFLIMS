<?php

namespace App\Services\Reports;

use App\Models\Payment;
use App\Models\PaymentEvent;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Số liệu kinh doanh cho dashboard/báo cáo quản trị, chỉ đọc từ dữ liệu thật:
 *  - Vé: bookings đã thanh toán (theo paid_at), giảm giá từ bookings.discount_amount.
 *  - Đồ ăn: concession_orders đã thanh toán (theo paid_at, theo cinema_id của đơn).
 *  - Thực thu = tiền vé + tiền đồ ăn − giảm giá.
 * Mọi truy vấn đều bị giới hạn trong các rạp được phân công ($cinemaIds).
 */
class BusinessReport
{
    public const GROUPS = ['day' => 'Ngày', 'week' => 'Tuần', 'month' => 'Tháng'];

    public function __construct(
        private CarbonInterface $from,
        private CarbonInterface $to,
        private Collection $cinemaIds,
        private ?int $cinemaId = null,
    ) {
        if ($this->cinemaId) {
            $this->cinemaIds = $this->cinemaIds->filter(fn ($id) => (int) $id === $this->cinemaId)->values();
        }
    }

    public function paidBookings(): Builder
    {
        return DB::table('bookings')
            ->join('showtimes', 'bookings.showtime_id', '=', 'showtimes.id')
            ->join('rooms', 'showtimes.room_id', '=', 'rooms.id')
            ->where('bookings.payment_status', 'paid')
            ->whereNotNull('bookings.paid_at')
            ->whereBetween('bookings.paid_at', [$this->from, $this->to])
            ->whereIn('rooms.cinema_id', $this->cinemaIds);
    }

    public function paidFood(): Builder
    {
        return DB::table('concession_orders')
            ->where('concession_orders.status', 'paid')
            ->whereNotNull('concession_orders.paid_at')
            ->whereBetween('concession_orders.paid_at', [$this->from, $this->to])
            ->whereIn('concession_orders.cinema_id', $this->cinemaIds);
    }

    public function summary(): array
    {
        $tickets = (clone $this->paidBookings())
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(bookings.total_amount), 0) AS revenue, COALESCE(SUM(bookings.discount_amount), 0) AS discount')
            ->first();
        $food = (clone $this->paidFood())
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(concession_orders.total_amount), 0) AS revenue')
            ->first();
        $ticketCount = DB::table('booking_seats')
            ->whereIn('booking_id', (clone $this->paidBookings())->select('bookings.id'))
            ->count();
        // Tiền chênh lệch thu thêm ở quầy khi khách dùng sai vé ưu đãi.
        $proofExtra = (float) DB::table('booking_seats')
            ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
            ->join('showtimes', 'bookings.showtime_id', '=', 'showtimes.id')
            ->join('rooms', 'showtimes.room_id', '=', 'rooms.id')
            ->where('booking_seats.proof_status', 'rejected')
            ->whereNotNull('booking_seats.proof_extra_collected_at')
            ->where('bookings.payment_status', 'paid')
            ->whereBetween('booking_seats.proof_extra_collected_at', [$this->from, $this->to])
            ->whereIn('rooms.cinema_id', $this->cinemaIds)
            ->sum('booking_seats.proof_extra_amount');
        $net = (float) $tickets->revenue + (float) $food->revenue - (float) $tickets->discount + $proofExtra;

        return [
            'proof_extra' => $proofExtra,
            'ticket_revenue' => (float) $tickets->revenue,
            'food_revenue' => (float) $food->revenue,
            'discount' => (float) $tickets->discount,
            'net_revenue' => $net,
            'bookings' => (int) $tickets->orders,
            'food_orders' => (int) $food->orders,
            'tickets' => $ticketCount,
            // Trung bình mỗi đơn vé: chỉ tiền vé thực thu, không cộng đơn đồ ăn bán riêng.
            'average_order' => $tickets->orders > 0
                ? ((float) $tickets->revenue - (float) $tickets->discount + $proofExtra) / (int) $tickets->orders
                : 0,
        ];
    }

    /** Doanh thu theo ngày / tuần / tháng, gồm cả kỳ không có giao dịch. */
    public function trend(string $group = 'day'): Collection
    {
        $keyFor = fn (CarbonInterface $date) => match ($group) {
            'week' => $date->copy()->startOfWeek()->toDateString(),
            'month' => $date->copy()->startOfMonth()->toDateString(),
            default => $date->toDateString(),
        };
        $buckets = collect(CarbonPeriod::create($this->from->copy()->startOfDay(), $this->to->copy()->startOfDay()))
            ->mapWithKeys(fn ($date) => [$keyFor($date) => ['tickets' => 0.0, 'food' => 0.0, 'discount' => 0.0]]);

        $ticketRows = (clone $this->paidBookings())
            ->selectRaw('DATE(bookings.paid_at) AS d, SUM(bookings.total_amount) AS revenue, SUM(bookings.discount_amount) AS discount')
            ->groupByRaw('DATE(bookings.paid_at)')
            ->get();
        foreach ($ticketRows as $row) {
            $key = $keyFor(\Illuminate\Support\Carbon::parse($row->d));
            $bucket = $buckets[$key] ?? ['tickets' => 0.0, 'food' => 0.0, 'discount' => 0.0];
            $bucket['tickets'] += (float) $row->revenue;
            $bucket['discount'] += (float) $row->discount;
            $buckets[$key] = $bucket;
        }
        $foodRows = (clone $this->paidFood())
            ->selectRaw('DATE(concession_orders.paid_at) AS d, SUM(concession_orders.total_amount) AS revenue')
            ->groupByRaw('DATE(concession_orders.paid_at)')
            ->get();
        foreach ($foodRows as $row) {
            $key = $keyFor(\Illuminate\Support\Carbon::parse($row->d));
            $bucket = $buckets[$key] ?? ['tickets' => 0.0, 'food' => 0.0, 'discount' => 0.0];
            $bucket['food'] += (float) $row->revenue;
            $buckets[$key] = $bucket;
        }

        return $buckets->map(function ($bucket, $key) use ($group) {
            $start = \Illuminate\Support\Carbon::parse($key);

            return $bucket + [
                'start' => $start,
                'label' => match ($group) {
                    'week' => 'Tuần '.$start->format('d/m'),
                    'month' => $start->format('m/Y'),
                    default => $start->format('d/m'),
                },
                'net' => $bucket['tickets'] + $bucket['food'] - $bucket['discount'],
            ];
        })->values();
    }

    public function byCinema(): Collection
    {
        $tickets = (clone $this->paidBookings())
            ->groupBy('rooms.cinema_id')
            ->selectRaw('rooms.cinema_id, COUNT(*) AS orders, SUM(bookings.total_amount) AS tickets, SUM(bookings.discount_amount) AS discount')
            ->get()->keyBy('cinema_id');
        $food = (clone $this->paidFood())
            ->groupBy('concession_orders.cinema_id')
            ->selectRaw('concession_orders.cinema_id, SUM(concession_orders.total_amount) AS food')
            ->get()->keyBy('cinema_id');

        return DB::table('cinemas')->whereIn('id', $this->cinemaIds)->orderBy('name')->get(['id', 'name'])
            ->map(function ($cinema) use ($tickets, $food) {
                $t = $tickets[$cinema->id] ?? null;
                $ticketRevenue = (float) ($t->tickets ?? 0);
                $foodRevenue = (float) ($food[$cinema->id]->food ?? 0);
                $discount = (float) ($t->discount ?? 0);

                return (object) [
                    'name' => $cinema->name,
                    'orders' => (int) ($t->orders ?? 0),
                    'tickets' => $ticketRevenue,
                    'food' => $foodRevenue,
                    'discount' => $discount,
                    'net' => $ticketRevenue + $foodRevenue - $discount,
                ];
            })
            ->sortByDesc('net')
            ->values();
    }

    public function topMovies(int $limit = 10): Collection
    {
        return (clone $this->paidBookings())
            ->join('movies', 'showtimes.movie_id', '=', 'movies.id')
            ->leftJoinSub(
                DB::table('booking_seats')->selectRaw('booking_id, COUNT(*) AS seats')->groupBy('booking_id'),
                'bs',
                'bs.booking_id',
                '=',
                'bookings.id'
            )
            ->groupBy('movies.id', 'movies.title')
            ->selectRaw('movies.title, COUNT(bookings.id) AS orders, COALESCE(SUM(bs.seats), 0) AS tickets, SUM(bookings.total_amount) AS revenue')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();
    }

    /**
     * Số vé đã bán theo giờ bắt đầu suất chiếu (giờ đông khách), đủ các giờ mở cửa.
     *
     * @return Collection<int, array{hour: int, tickets: int}>
     */
    public function ticketsByHour(): Collection
    {
        $counts = (clone $this->paidBookings())
            ->join('booking_seats', 'booking_seats.booking_id', '=', 'bookings.id')
            ->selectRaw('HOUR(showtimes.starts_at) AS hour, COUNT(booking_seats.id) AS tickets')
            ->groupByRaw('HOUR(showtimes.starts_at)')
            ->pluck('tickets', 'hour')
            ->map(fn ($tickets) => (int) $tickets);

        $open = (int) substr((string) config('cinema.opening_time', '08:00'), 0, 2);
        $close = (int) substr((string) config('cinema.closing_time', '23:00'), 0, 2);
        $hours = range(min($open, $counts->keys()->min() ?? $open), max($close, $counts->keys()->max() ?? $close));

        return collect($hours)->map(fn (int $hour) => ['hour' => $hour, 'tickets' => $counts[$hour] ?? 0]);
    }

    public function foodByProduct(int $limit = 15): Collection
    {
        return DB::table('concession_order_items')
            ->whereIn('concession_order_id', (clone $this->paidFood())->select('concession_orders.id'))
            ->groupBy('product_name')
            ->selectRaw('product_name, SUM(quantity) AS quantity, SUM(line_total) AS revenue')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();
    }

    /**
     * Tỷ lệ lấp đầy theo phòng cho các suất chiếu bắt đầu trong kỳ:
     * ghế đã bán (đơn đã thanh toán) / tổng ghế đang hoạt động của các suất.
     */
    public function occupancyByRoom(): Collection
    {
        $showtimes = $this->showtimesInRange()
            ->join('cinemas', 'rooms.cinema_id', '=', 'cinemas.id')
            ->groupBy('rooms.id', 'rooms.name', 'cinemas.name')
            ->selectRaw('cinemas.name AS cinema, rooms.name AS room, COUNT(showtimes.id) AS showtimes, SUM(COALESCE(cap.seats, 0)) AS capacity, SUM(COALESCE(sold.seats, 0)) AS sold')
            ->orderByDesc('sold')
            ->get();

        return $showtimes->each(function ($row) {
            $row->occupancy = $row->capacity > 0 ? round($row->sold / $row->capacity * 100, 1) : 0;
        });
    }

    public function topShowtimes(int $limit = 10): Collection
    {
        return $this->showtimesInRange()
            ->join('movies', 'showtimes.movie_id', '=', 'movies.id')
            ->join('cinemas', 'rooms.cinema_id', '=', 'cinemas.id')
            ->selectRaw('showtimes.id, showtimes.starts_at, movies.title, rooms.name AS room, cinemas.name AS cinema, COALESCE(cap.seats, 0) AS capacity, COALESCE(sold.seats, 0) AS sold')
            ->orderByDesc('sold')
            ->limit($limit)
            ->get()
            ->each(function ($row) {
                $row->occupancy = $row->capacity > 0 ? round($row->sold / $row->capacity * 100, 1) : 0;
            });
    }

    /** Hoạt động nhân viên trong kỳ: vé bán tại quầy, đơn đồ ăn thu tiền, vé đã soát. */
    public function staffActivity(): Collection
    {
        $sales = (clone $this->paidBookings())
            ->whereNotNull('bookings.sold_by')
            ->groupBy('bookings.sold_by')
            ->selectRaw('bookings.sold_by AS user_id, COUNT(*) AS orders, SUM(bookings.total_amount - COALESCE(bookings.discount_amount, 0)) AS revenue')
            ->get()->keyBy('user_id');
        $food = (clone $this->paidFood())
            ->whereNotNull('concession_orders.paid_by')
            ->groupBy('concession_orders.paid_by')
            ->selectRaw('concession_orders.paid_by AS user_id, COUNT(*) AS orders, SUM(concession_orders.total_amount) AS revenue')
            ->get()->keyBy('user_id');
        $scans = DB::table('booking_seats')
            ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
            ->join('showtimes', 'bookings.showtime_id', '=', 'showtimes.id')
            ->join('rooms', 'showtimes.room_id', '=', 'rooms.id')
            ->whereIn('rooms.cinema_id', $this->cinemaIds)
            ->whereNotNull('booking_seats.checked_in_by')
            ->whereBetween('booking_seats.ticket_used_at', [$this->from, $this->to])
            ->groupBy('booking_seats.checked_in_by')
            ->selectRaw('booking_seats.checked_in_by AS user_id, COUNT(*) AS scans')
            ->get()->keyBy('user_id');

        $ids = $sales->keys()->merge($food->keys())->merge($scans->keys())->unique();

        return DB::table('users')->whereIn('id', $ids)->get(['id', 'name', 'role'])
            ->map(fn ($user) => (object) [
                'name' => $user->name,
                'role' => $user->role,
                'ticket_orders' => (int) ($sales[$user->id]->orders ?? 0),
                'ticket_revenue' => (float) ($sales[$user->id]->revenue ?? 0),
                'food_orders' => (int) ($food[$user->id]->orders ?? 0),
                'food_revenue' => (float) ($food[$user->id]->revenue ?? 0),
                'scans' => (int) ($scans[$user->id]->scans ?? 0),
            ])
            ->sortByDesc(fn ($row) => $row->ticket_revenue + $row->food_revenue)
            ->values();
    }

    /**
     * Giao dịch cần chú ý (không phụ thuộc kỳ lọc): thanh toán online còn "pending"
     * và callback thành công đến muộn (late_success) cần hoàn tiền / đối soát thủ công.
     */
    public function attention(): array
    {
        $scope = fn ($query) => $query->where(function ($inner) {
            $inner->whereHas('booking.showtime.room', fn ($room) => $room->whereIn('cinema_id', $this->cinemaIds))
                ->orWhereHas('concessionOrder', fn ($order) => $order->whereIn('cinema_id', $this->cinemaIds));
        });

        $pending = Payment::query()->where('status', 'pending')->tap($scope);
        $late = PaymentEvent::query()
            ->where('outcome', PaymentEvent::OUTCOME_LATE_SUCCESS)
            ->whereHas('payment', $scope);

        return [
            'pending_count' => (clone $pending)->count(),
            'pending_amount' => (float) (clone $pending)->sum('amount'),
            'pending_stale' => (clone $pending)->where('created_at', '<', now()->subMinutes(30))->count(),
            'pending_list' => (clone $pending)->with('booking')->oldest()->limit(10)->get(),
            'late_success_count' => (clone $late)->count(),
            'late_success_list' => (clone $late)->with('payment.booking')->latest()->limit(10)->get(),
        ];
    }

    private function showtimesInRange(): Builder
    {
        $capacity = DB::table('seats')->where('is_active', true)->groupBy('room_id')->selectRaw('room_id, COUNT(*) AS seats');
        $sold = DB::table('booking_seats')
            ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
            ->where('bookings.payment_status', 'paid')
            ->where('bookings.status', 'confirmed')
            ->groupBy('booking_seats.showtime_id')
            ->selectRaw('booking_seats.showtime_id, COUNT(*) AS seats');

        return DB::table('showtimes')
            ->join('rooms', 'showtimes.room_id', '=', 'rooms.id')
            ->leftJoinSub($capacity, 'cap', 'cap.room_id', '=', 'rooms.id')
            ->leftJoinSub($sold, 'sold', 'sold.showtime_id', '=', 'showtimes.id')
            ->where('showtimes.status', '!=', 'cancelled')
            ->whereBetween('showtimes.starts_at', [$this->from, $this->to])
            ->whereIn('rooms.cinema_id', $this->cinemaIds);
    }
}
