<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use App\Services\PricingHolidayCalendar;
use App\Services\SeatAvailabilityService;
use App\Services\ShowtimeRules;
use App\Services\SingleSeatRule;
use App\Services\TicketPriceCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
        ]);
        $user = $request->user();
        $cinemaId = $filters['cinema_id'] ?? $user->cinema_id;
        if ($cinemaId !== null) {
            abort_unless($user->canManageCinema((int) $cinemaId), 403);
        } elseif (! $user->canManageCinema(null)) {
            abort(403);
        }

        $date = $filters['date'] ?? now()->toDateString();
        $showtimes = Showtime::query()
            ->with(['movie', 'room.cinema', 'format'])
            ->where('status', 'scheduled')
            ->whereDate('starts_at', $date)
            ->where('starts_at', '>', now())
            ->whereHas('movie', fn ($movie) => $movie->where('status', '!=', 'inactive'))
            ->whereHas('room', fn ($room) => $room
                ->where('is_active', true)
                ->whereHas('cinema', fn ($cinema) => $cinema
                    ->where('is_active', true)
                    ->when($cinemaId, fn ($query) => $query->whereKey($cinemaId))))
            ->when($filters['movie_id'] ?? null, fn ($query, $movieId) => $query->where('movie_id', $movieId))
            ->orderBy('starts_at')
            ->get();

        $todaySalesQuery = Booking::query()
            ->where('user_id', $user->id)
            ->where('status', 'confirmed')
            ->where('payment_status', 'paid')
            ->where('payment_method', 'cash')
            ->whereDate('created_at', now()->toDateString());
        $todaySales = (clone $todaySalesQuery)
            ->with(['showtime.movie'])
            ->withCount('bookingSeats')
            ->latest()
            ->limit(5)
            ->get();
        $todayComboRevenue = (float) ConcessionOrder::query()
            ->where('user_id', $user->id)
            ->where('payment_method', 'cash')
            ->where('payment_status', 'paid')
            ->whereDate('created_at', now()->toDateString())
            ->sum('total_amount');
        $todayStats = [
            'orders' => (clone $todaySalesQuery)->count(),
            'tickets' => BookingSeat::query()
                ->whereHas('booking', fn ($booking) => $booking->whereIn(
                    'id',
                    (clone $todaySalesQuery)->select('id')
                ))
                ->count(),
            'revenue' => (float) (clone $todaySalesQuery)->sum('total_amount') + $todayComboRevenue,
        ];
        $cinemas = $user->canManageCinema(null)
            ? Cinema::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('staff.dashboard', compact(
            'showtimes',
            'todaySales',
            'todayStats',
            'cinemas',
            'cinemaId',
            'date',
            'filters'
        ));
    }

    public function showtime(
        Request $request,
        Showtime $showtime,
        SeatAvailabilityService $availability,
        TicketPriceCalculator $prices
    ) {
        $this->authorizeShowtime($request, $showtime);
        $showtime->load(['movie', 'room.cinema', 'format']);
        $this->assertSellableShowtime($showtime);
        $seats = Seat::query()
            ->where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get();
        $occupiedSeatIds = $availability->occupiedSeatIds($showtime->id);
        $priceMap = $prices->pricesForSeats($showtime, $seats);
        $products = ConcessionProduct::query()
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('staff.pos.showtime', compact(
            'showtime',
            'seats',
            'occupiedSeatIds',
            'priceMap',
            'products'
        ));
    }

    public function seatStatus(
        Request $request,
        Showtime $showtime,
        SeatAvailabilityService $availability,
        TicketPriceCalculator $prices
    ): JsonResponse {
        $this->authorizeShowtime($request, $showtime);
        $showtime->load(['movie', 'room.cinema', 'format']);
        $this->assertSellableShowtime($showtime);

        $seats = Seat::query()
            ->where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get();
        $occupied = array_fill_keys($availability->occupiedSeatIds($showtime->id), true);
        $priceMap = $prices->pricesForSeats($showtime, $seats);

        return response()->json([
            'seats' => $seats->map(fn (Seat $seat) => [
                'id' => $seat->id,
                'active' => $seat->is_active,
                'occupied' => isset($occupied[$seat->id]),
                'price' => $priceMap->get($seat->id),
            ]),
        ]);
    }

    public function store(
        Request $request,
        SeatAvailabilityService $availability,
        SingleSeatRule $singleSeatRule,
        TicketPriceCalculator $priceCalculator
    ) {
        $data = $request->validate([
            'showtime_id' => ['required', 'integer', 'exists:showtimes,id'],
            'seats' => ['required', 'array', 'min:1', 'max:10'],
            'seats.*' => ['required', 'integer', 'distinct', 'exists:seats,id'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*' => ['required', 'integer', 'min:0', 'max:50'],
        ]);

        $quantities = [];
        foreach ($data['items'] ?? [] as $productId => $quantity) {
            if (! ctype_digit((string) $productId)) {
                throw ValidationException::withMessages([
                    'items' => 'Có sản phẩm không hợp lệ trong đơn hàng.',
                ]);
            }

            if ((int) $quantity > 0) {
                $quantities[(int) $productId] = (int) $quantity;
            }
        }
        ksort($quantities);

        $showtimeSnapshot = Showtime::with('room')->findOrFail($data['showtime_id']);
        $this->authorizeShowtime($request, $showtimeSnapshot);

        if ($showtimeSnapshot->starts_at) {
            app(PricingHolidayCalendar::class)->datesForYear((int) $showtimeSnapshot->starts_at->year);
        }

        $booking = DB::transaction(function () use (
            $request,
            $data,
            $quantities,
            $showtimeSnapshot,
            $availability,
            $singleSeatRule,
            $priceCalculator
        ) {
            $room = Room::whereKey($showtimeSnapshot->room_id)
                ->lockForUpdate()
                ->firstOrFail();
            $movie = Movie::whereKey($showtimeSnapshot->movie_id)
                ->lockForUpdate()
                ->firstOrFail()
                ->load('formats');
            $showtime = Showtime::whereKey($showtimeSnapshot->id)
                ->lockForUpdate()
                ->firstOrFail()
                ->load('format');
            $room->load(['cinema', 'formats']);

            abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);
            if (
                $showtime->status !== 'scheduled'
                || $showtime->starts_at->isPast()
                || ! $room->is_active
                || ! $room->cinema?->is_active
                || $movie->status === 'inactive'
                || ! $showtime->format?->is_active
                || ! ShowtimeRules::supportsFormat(
                    $movie->formats->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    $room->formats->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    (int) $showtime->format_id
                )
            ) {
                throw ValidationException::withMessages([
                    'showtime_id' => 'Suất chiếu không còn hợp lệ hoặc không nhận bán vé.',
                ]);
            }

            $seats = Seat::query()
                ->whereIn('id', $data['seats'])
                ->where('room_id', $room->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($seats->count() !== count($data['seats'])) {
                throw ValidationException::withMessages([
                    'seats' => 'Có ghế không hợp lệ, bị khóa hoặc không thuộc phòng này.',
                ]);
            }

            $occupiedSeatIds = $availability->occupiedSeatIds($showtime->id);
            if (array_intersect($data['seats'], $occupiedSeatIds) !== []) {
                throw ValidationException::withMessages([
                    'seats' => 'Một hoặc nhiều ghế vừa được bán hoặc đang được giữ. Vui lòng tải lại sơ đồ.',
                ]);
            }

            $roomSeats = Seat::query()
                ->where('room_id', $room->id)
                ->orderBy('row_number')
                ->orderBy('seat_number')
                ->get();
            if ($singleSeatRule->leavesSingleSeat($roomSeats, $occupiedSeatIds, $data['seats'])) {
                throw ValidationException::withMessages([
                    'seats' => 'Lựa chọn sẽ để lại một ghế trống đơn lẻ. Vui lòng chọn ghế khác.',
                ]);
            }

            $products = collect();
            if ($quantities !== []) {
                $products = ConcessionProduct::query()
                    ->whereIn('id', array_keys($quantities))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($quantities as $productId => $quantity) {
                    $product = $products->get($productId);
                    if (
                        ! $product
                        || ! $product->is_active
                        || $product->stock_quantity < $quantity
                    ) {
                        throw ValidationException::withMessages([
                            'items' => 'Combo đã hết hàng hoặc không đủ số lượng. Vui lòng tải lại và chọn lại.',
                        ]);
                    }
                }
            }

            $seatPrices = $priceCalculator->pricesForSeats($showtime, $seats);
            $ticketTotal = (float) $seatPrices->sum();
            $concessionTotal = 0.0;
            foreach ($quantities as $productId => $quantity) {
                $concessionTotal += (float) $products->get($productId)->price * $quantity;
            }

            $bookingCode = Booking::generateBookingCode();
            $booking = Booking::create([
                'user_id' => $request->user()->id,
                'showtime_id' => $showtime->id,
                'booking_code' => $bookingCode,
                'total_amount' => $ticketTotal,
                'status' => 'confirmed',
                'payment_method' => 'cash',
                'payment_status' => 'paid',
                'paid_at' => now(),
                'qr_code' => Booking::generateQrSvg($bookingCode),
                'ticket_status' => 'available',
            ]);

            foreach ($seats as $seat) {
                BookingSeat::create([
                    'booking_id' => $booking->id,
                    'showtime_id' => $showtime->id,
                    'seat_id' => $seat->id,
                    'price' => $seatPrices[$seat->id],
                ]);
            }

            if ($quantities !== []) {
                $orderCode = 'CB-'.now()->format('YmdHis').'-'.strtoupper(Str::random(5));
                $order = ConcessionOrder::create([
                    'user_id' => $request->user()->id,
                    'booking_id' => $booking->id,
                    'order_code' => $orderCode,
                    'subtotal' => $concessionTotal,
                    'discount_amount' => 0,
                    'total_amount' => $concessionTotal,
                    'status' => 'confirmed',
                    'payment_method' => 'cash',
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ]);

                foreach ($quantities as $productId => $quantity) {
                    $product = $products->get($productId);
                    $product->decrement('stock_quantity', $quantity);
                    $unitPrice = (float) $product->price;
                    $order->items()->create([
                        'concession_product_id' => $product->id,
                        'product_name' => $product->name,
                        'unit_price' => $unitPrice,
                        'quantity' => $quantity,
                        'subtotal' => $unitPrice * $quantity,
                    ]);
                }
            }

            return $booking;
        }, 3);

        return redirect()->route('staff.pos.receipt', $booking);
    }

    public function receipt(Request $request, Booking $booking)
    {
        $booking->load(['showtime.room.cinema', 'showtime.movie', 'bookingSeats.seat', 'concessionOrder.items']);
        $this->authorizeShowtime($request, $booking->showtime);
        abort_unless(
            $booking->user_id === $request->user()->id
                || in_array($request->user()->role, [
                    User::ROLE_ADMIN,
                    User::ROLE_SUPER_ADMIN,
                    User::ROLE_BRANCH_MANAGER,
                ], true),
            403
        );

        return view('staff.pos.receipt', compact('booking'));
    }

    private function authorizeShowtime(Request $request, Showtime $showtime): void
    {
        $showtime->loadMissing('room');
        abort_unless($request->user()->canManageCinema((int) $showtime->room->cinema_id), 403);
    }

    private function assertSellableShowtime(Showtime $showtime): void
    {
        abort_unless(
            $showtime->status === 'scheduled'
                && $showtime->starts_at->isFuture()
                && $showtime->room->is_active
                && $showtime->room->cinema?->is_active
                && $showtime->movie->status !== 'inactive'
                && $showtime->format?->is_active,
            404
        );
    }
}
