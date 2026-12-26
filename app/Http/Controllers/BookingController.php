<?php

namespace App\Http\Controllers;

use App\Support\CatalogCache;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\ConcessionProduct;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Promotion;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Services\Booking\BookingCancellationService;
use App\Services\Booking\BookingConfirmationService;
use App\Services\Booking\BookingReleaser;
use App\Services\Booking\CustomerSchedule;
use App\Services\Booking\MovieSaleStatus;
use App\Services\Booking\SeatOccupancy;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use App\Services\ShowtimeRules;
use App\Services\SingleSeatRule;
use App\Services\TicketTypePricing;
use App\Services\Ticket\DiscountProofs;
use App\Services\TicketPriceCalculator;
use App\Support\MovieGenres;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Models\EmailLog;
use App\Services\Mail\ConfirmationMailer;

class BookingController extends Controller
{
    private const MOCK_PAYMENT_METHOD = 'mock_test';

    public function __construct(private BookingReleaser $releaser)
    {
    }

    public function index(Request $request)
    {
        $this->expirePendingHolds();

        $cities = CatalogCache::remember('showtime-cities', fn () => Cinema::query()
            ->where('is_active', true)
            ->whereNotNull('city')
            ->where('city', '<>', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city'));
        $formats = CatalogCache::remember('showtime-formats', fn () => Format::query()
            ->where('is_active', true)
            ->whereIn('slug', ['2d', '3d', 'imax'])
            ->orderBy('id')
            ->get());
        $genres = CatalogCache::remember('public-genres', fn () => MovieGenres::options(
            Movie::query()
                ->whereIn('status', ['now_showing', 'coming_soon'])
                ->where('age_rating', '<>', 'C')
                ->pluck('genre')
        ));

        $filters = $this->lenientFilters($request, [
            'city' => ['nullable', 'string', Rule::in($cities->all())],
            'cinema_id' => ['nullable', 'integer', Rule::exists('cinemas', 'id')->where('is_active', true)],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'search' => ['nullable', 'string', 'max:100'],
            'genre' => ['nullable', 'string', Rule::in($genres)],
            'format' => ['nullable', 'string', Rule::in($formats->pluck('slug')->all())],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
        ]);
        if (! empty($filters['city']) && ! empty($filters['cinema_id'])
            && ! Cinema::query()->whereKey($filters['cinema_id'])->where('city', $filters['city'])->exists()) {
            // Rạp không thuộc thành phố đang lọc: bỏ lọc rạp, giữ lọc thành phố.
            unset($filters['cinema_id']);
        }

        $baseQuery = CustomerSchedule::query($filters);
        $showDates = (clone $baseQuery)
            ->where('starts_at', '>=', now())
            ->selectRaw('DATE(starts_at) as show_date')
            ->distinct()
            ->orderBy('show_date')
            ->pluck('show_date')
            ->map(fn ($showDate) => (string) $showDate)
            ->values();
        $date = $filters['date'] ?? $showDates->first() ?? now()->toDateString();
        $showtimes = (clone $baseQuery)
            ->with([
                'movie.format',
                'room.cinema',
                'room.format',
                'room' => fn ($room) => $room->withCount([
                    'seats as active_seats_count' => fn ($seats) => $seats->where('is_active', true),
                ]),
                'format',
            ])
            ->withCount([
                'bookingSeats as unavailable_seats_count' => fn ($bookingSeats) => $bookingSeats
                    ->whereNull('released_at')
                    ->whereHas('booking', fn ($booking) => $booking->occupyingSeats()),
            ])
            ->whereDate('starts_at', $date)
            ->orderBy('starts_at')
            ->get();
        $cinemas = Cinema::query()
            ->where('is_active', true)
            ->when(
                ! empty($filters['city']),
                fn ($query) => $query->where('city', $filters['city'])
            )
            ->orderBy('name')
            ->get();
        $selectedMovie = ! empty($filters['movie_id'])
            ? Movie::query()->find($filters['movie_id'])
            : null;
        $hasSelectedMovieShowtimes = $selectedMovie
            ? CustomerSchedule::query(['movie_id' => $selectedMovie->getKey()])->exists()
            : false;

        // Không có suất để hiện thì gợi ý ngay các phim đang bán vé, sắp theo suất gần nhất.
        $moviesOnSale = $showtimes->isEmpty() && MovieSaleStatus::nextShowtimes()->isNotEmpty()
            ? Movie::query()
                ->whereIn('id', MovieSaleStatus::nextShowtimes()->keys())
                ->with(['formats', 'format'])
                ->withAvg('reviews', 'rating')
                ->withCount('reviews')
                ->get()
                ->sortBy(fn (Movie $movie) => MovieSaleStatus::nextShowtimes()->get($movie->getKey()))
                ->take(5)
            : collect();

        return view('bookings.index', compact(
            'moviesOnSale',
            'showtimes',
            'cities',
            'cinemas',
            'genres',
            'date',
            'showDates',
            'formats',
            'filters',
            'selectedMovie',
            'hasSelectedMovieShowtimes'
        ));
    }

    public function history(Request $request)
    {
        $this->expirePendingHolds();

        $filters = $this->lenientFilters($request, [
            'status' => ['nullable', 'in:upcoming,used,cancelled,pending'],
        ]);
        $query = auth()->user()
            ->bookings()
            ->with([
                'showtime.movie',
                'showtime.room.cinema',
                'bookingSeats.seat',
                'concessionOrders',
            ]);

        match ($filters['status'] ?? null) {
            'upcoming' => $query
                ->where('status', 'confirmed')
                ->whereHas('showtime', fn ($showtime) => $showtime->where('ends_at', '>', now())),
            'used' => $query
                ->where('status', 'confirmed')
                ->whereHas('showtime', fn ($showtime) => $showtime->where('ends_at', '<=', now())),
            'cancelled' => $query->where('status', 'cancelled'),
            'pending' => $query->where('status', 'pending'),
            default => $query,
        };

        $bookings = $query->orderByDesc('created_at')->paginate(10)->withQueryString();

        // Số vé trong từng mục, hiện cạnh tên mục để khách biết bấm vào có gì.
        $base = fn () => auth()->user()->bookings();
        $counts = [
            'all' => $base()->count(),
            'upcoming' => $base()->where('status', 'confirmed')
                ->whereHas('showtime', fn ($showtime) => $showtime->where('ends_at', '>', now()))->count(),
            'used' => $base()->where('status', 'confirmed')
                ->whereHas('showtime', fn ($showtime) => $showtime->where('ends_at', '<=', now()))->count(),
            'cancelled' => $base()->where('status', 'cancelled')->count(),
            'pending' => $base()->where('status', 'pending')->count(),
        ];

        return view('bookings.history', compact('bookings', 'counts'));
    }

    public function selectSeats(Showtime $showtime)
    {
        $this->expirePendingHolds();
        $showtime->load(['movie.format', 'movie.formats', 'room.cinema', 'room.format', 'room.formats', 'format']);

        abort_if(ShowtimeRules::unavailableMessage($showtime) !== null, 404);

        $seats = Seat::where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get();
        $activeHold = $this->activeHold(auth()->id(), $showtime->id);
        $ownHeldSeatIds = $activeHold
            ? $activeHold->bookingSeats()->pluck('seat_id')->map(fn ($id) => (int) $id)->all()
            : [];

        $seatStatuses = app(SeatOccupancy::class)->statuses((int) $showtime->id, $activeHold?->id);
        $bookedSeatIds = array_keys(array_filter($seatStatuses, fn ($status) => $status === 'booked'));
        $heldSeatIds = array_keys(array_filter($seatStatuses, fn ($status) => $status === 'held'));

        $priceMap = app(TicketPriceCalculator::class)->pricesForSeats($showtime, $seats);
        $holdRemainingSeconds = $activeHold
            ? $this->remainingHoldSeconds($activeHold)
            : 0;

        return view(
            'bookings.seats',
            compact(
                'showtime',
                'seats',
                'bookedSeatIds',
                'heldSeatIds',
                'ownHeldSeatIds',
                'activeHold',
                'holdRemainingSeconds',
                'priceMap'
            )
        );
    }

    public function checkSeatSelection(
        Request $request,
        Showtime $showtime
    ): JsonResponse {
        $validated = $request->validate([
            'seats' => ['present', 'array', 'max:10'],
            'seats.*' => ['required', 'integer', 'distinct', 'exists:seats,id'],
        ], [
            'seats.max' => 'Mỗi lần chỉ được đặt tối đa 10 ghế.',
            'seats.*.distinct' => 'Ghế được chọn không được trùng nhau.',
            'seats.*.exists' => 'Ghế không còn tồn tại. Vui lòng tải lại sơ đồ ghế.',
        ]);

        try {
            $result = DB::transaction(function () use ($validated, $showtime, $request) {
                $lockedShowtime = Showtime::whereKey($showtime->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedShowtime->load(['movie.format', 'movie.formats', 'room.cinema', 'room.format', 'room.formats', 'format']);

                if ($message = $this->showtimeUnavailableMessage($lockedShowtime)) {
                    return [
                        'valid' => false,
                        'message' => $message,
                        'showtimeAvailable' => false,
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => [],
                    ];
                }

                $this->expirePendingHolds();
                $activeHold = $this->activeHold($request->user()->id, $lockedShowtime->id, lock: true);
                $selectedIds = array_map('intval', $validated['seats']);

                // Đơn đã chuyển sang cổng thanh toán: số tiền đã gửi cho cổng, không được đổi ghế nữa
                // (nếu không, khách trả tiền cho ghế cũ nhưng nhận ghế mới).
                if ($activeHold && $this->releaser->hasPendingGatewayPayment($activeHold)) {
                    return [
                        'valid' => false,
                        'message' => 'Đơn đang chờ tiền về theo cách thanh toán bạn đã chọn nên chưa đổi được ghế. Nếu chưa chuyển khoản, hãy mở lại trang mã QR và bấm "Bỏ mã QR này".',
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => [],
                        'hold' => $this->holdPayload($activeHold),
                    ];
                }

                // Bỏ chọn hết ghế: hủy đơn giữ chỗ thay vì để lại một đơn 0 ghế.
                if ($selectedIds === []) {
                    if ($activeHold) {
                        $this->releaser->releaseLocked($activeHold, ['payment_status' => 'cancelled'], 'Khách bỏ chọn tất cả ghế.');
                    }

                    return [
                        'valid' => true,
                        'message' => null,
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => [],
                        'hold' => null,
                    ];
                }

                if (! $activeHold && $this->otherActiveHoldCount($request->user()->id) >= Booking::MAX_ACTIVE_HOLDS_PER_USER) {
                    return [
                        'valid' => false,
                        'message' => 'Bạn đang giữ quá nhiều đơn chưa thanh toán. Vui lòng thanh toán hoặc hủy bớt trước khi đặt thêm.',
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => [],
                    ];
                }
                $selectedSeats = Seat::whereIn('id', $selectedIds)
                    ->where('room_id', $lockedShowtime->room_id)
                    ->lockForUpdate()
                    ->get();

                if ($selectedSeats->count() !== count($selectedIds)) {
                    return [
                        'valid' => false,
                        'message' => 'Có ghế không thuộc phòng chiếu này. Vui lòng chọn lại.',
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => [],
                    ];
                }

                if ($selectedSeats->contains(fn (Seat $seat) => ! $seat->is_active)) {
                    return [
                        'valid' => false,
                        'message' => 'Một hoặc nhiều ghế đã ngừng sử dụng.',
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => [],
                    ];
                }

                $seatStatuses = app(SeatOccupancy::class)->statuses((int) $lockedShowtime->id, $activeHold?->id);
                $unavailableIds = array_values(array_intersect($selectedIds, array_keys($seatStatuses)));
                if ($unavailableIds !== []) {
                    $unavailableSeats = array_intersect_key($seatStatuses, array_flip($unavailableIds));
                    $firstUnavailable = $selectedSeats->first(
                        fn (Seat $seat) => in_array($seat->id, $unavailableIds, false)
                    );
                    $seatLabel = $firstUnavailable?->seat_code
                        ?: ($firstUnavailable
                            ? chr(64 + (int) $firstUnavailable->row_number).$firstUnavailable->seat_number
                            : null);
                    $firstStatus = $firstUnavailable
                        ? $unavailableSeats[$firstUnavailable->id]
                        : null;

                    return [
                        'valid' => false,
                        'message' => $firstStatus === 'booked'
                            ? "Ghế {$seatLabel} vừa có người khác đặt, vui lòng chọn ghế khác."
                            : "Ghế {$seatLabel} đang được khách khác giữ, vui lòng chọn ghế khác.",
                        'unavailableSeats' => $unavailableSeats,
                        'isolatedSeatIds' => [],
                        'hold' => $this->holdPayload($activeHold),
                    ];
                }

                // Báo ngay khi cách chọn để trống một ghế lẻ MỚI (bước "Tiếp tục" sẽ từ chối cách chọn này).
                // Khi đó KHÔNG giữ thêm ghế: nếu vẫn giữ, khách bị cảnh báo lại tạo ra ghế lẻ chặn người khác.
                $roomSeats = Seat::where('room_id', $lockedShowtime->room_id)
                    ->orderBy('row_number')
                    ->orderBy('seat_number')
                    ->get();
                $isolatedSeatIds = app(SingleSeatRule::class)->orphanedSeatIds(
                    $roomSeats,
                    $this->occupiedSeatIds($lockedShowtime->id, $activeHold?->id),
                    $selectedIds
                );
                if ($isolatedSeatIds !== []) {
                    $labels = $roomSeats->whereIn('id', $isolatedSeatIds)
                        ->map(fn (Seat $seat) => $seat->seat_code ?: chr(64 + (int) $seat->row_number).$seat->seat_number)
                        ->implode(', ');

                    return [
                        'valid' => true,
                        'message' => null,
                        'unavailableSeats' => [],
                        'isolatedSeatIds' => $isolatedSeatIds,
                        'singleSeatMessage' => "Cách chọn này bỏ trống một ghế lẻ ({$labels}), sau này khó có ai mua được. Vui lòng chọn thêm ghế đó hoặc chọn các ghế sát nhau.",
                        'hold' => $this->holdPayload($activeHold),
                    ];
                }

                $seatPrices = app(TicketPriceCalculator::class)->pricesForSeats($lockedShowtime, $selectedSeats);
                if ($activeHold) {
                    $activeHold->update(['total_amount' => $seatPrices->sum()]);
                } elseif ($selectedSeats->isNotEmpty()) {
                    $bookingCode = Booking::generateBookingCode();
                    $activeHold = Booking::create([
                        'user_id' => $request->user()->id,
                        'showtime_id' => $lockedShowtime->id,
                        'booking_code' => $bookingCode,
                        'total_amount' => $seatPrices->sum(),
                        'status' => 'pending',
                        'payment_status' => 'pending',
                        'hold_expires_at' => now()->addMinutes((int) config('cinema.hold_minutes', 10)),
                        'qr_code' => Booking::generateQrSvg($bookingCode),
                        'ticket_status' => 'available',
                    ]);
                }

                if ($activeHold) {
                    // Ghế vẫn được chọn thì giữ nguyên loại vé và ảnh giấy tờ khách đã gửi; chỉ bỏ các ghế khách bỏ chọn.
                    $currentSeats = $activeHold->bookingSeats()->get();
                    $dropped = $currentSeats->whereNotIn('seat_id', $selectedIds);
                    $activeHold->bookingSeats()->whereKey($dropped->modelKeys())->delete();
                    foreach ($selectedSeats->whereNotIn('id', $currentSeats->pluck('seat_id')) as $seat) {
                        BookingSeat::create([
                            'booking_id' => $activeHold->id,
                            'showtime_id' => $lockedShowtime->id,
                            'seat_id' => $seat->id,
                            'price' => $seatPrices[$seat->id],
                            'ticket_code' => BookingSeat::generateTicketCode(),
                        ]);
                    }
                    $this->applyKeptTicketTypes($activeHold);
                    $droppedPhotos = $dropped->pluck('proof_path')->filter()->all();
                    if ($droppedPhotos !== []) {
                        DB::afterCommit(fn () => array_map(app(DiscountProofs::class)->delete(...), $droppedPhotos));
                    }
                    // Số ghế đổi thì tổng tiền đổi: tính lại voucher (gỡ mã nếu không còn đủ điều kiện).
                    $promotionNotice = app(PromotionService::class)->recalculate($activeHold, $request->user(), Promotion::CHANNEL_ONLINE);
                }

                return [
                    'valid' => true,
                    'message' => null,
                    'promotionNotice' => $promotionNotice ?? null,
                    'unavailableSeats' => [],
                    'isolatedSeatIds' => [],
                    'singleSeatMessage' => null,
                    'hold' => $this->holdPayload($activeHold),
                ];
            }, 3);
        } catch (QueryException $exception) {
            if (! in_array($exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            return response()->json([
                'valid' => false,
                'message' => 'Ghế vừa được người khác giữ. Vui lòng tải lại sơ đồ ghế và chọn ghế khác.',
                'unavailableSeats' => [],
                'isolatedSeatIds' => [],
            ], 409);
        }

        return response()->json($result);
    }

    public function seatStatus(Showtime $showtime): JsonResponse
    {
        $showtime->load(['movie.format', 'movie.formats', 'room.cinema', 'room.format', 'room.formats', 'format']);
        if ($message = $this->showtimeUnavailableMessage($showtime)) {
            return response()->json([
                'valid' => false,
                'message' => $message,
            ], 409);
        }

        $this->expirePendingHolds();
        $activeHold = $this->activeHold(auth()->id(), $showtime->id);
        $occupied = app(SeatOccupancy::class)->statuses((int) $showtime->id, $activeHold?->id);

        $seatStatuses = Seat::query()
            ->where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get(['id', 'seat_code', 'row_number', 'seat_number', 'is_active'])
            ->mapWithKeys(function (Seat $seat) use ($occupied) {
                return [
                    $seat->id => ! $seat->is_active
                        ? 'inactive'
                        : ($occupied[$seat->id] ?? 'available'),
                ];
            });

        return response()->json([
            'valid' => true,
            'seatStatuses' => $seatStatuses,
            'hold' => $this->holdPayload($activeHold),
        ]);
    }

    private function showtimeUnavailableMessage(Showtime $showtime): ?string
    {
        return ShowtimeRules::unavailableMessage($showtime);
    }

    public function store(
        Request $request,
        Showtime $showtime,
        TicketPriceCalculator $priceCalculator,
        SingleSeatRule $singleSeatRule
    ) {
        $validated = $request->validate([
            'seats' => ['required', 'array', 'min:1', 'max:10'],
            'seats.*' => ['required', 'integer', 'distinct', 'exists:seats,id'],
        ], [
            'seats.required' => 'Vui lòng chọn ghế.',
            'seats.min' => 'Vui lòng chọn ít nhất một ghế.',
            'seats.max' => 'Mỗi lần chỉ được đặt tối đa 10 ghế.',
            'seats.*.distinct' => 'Ghế được chọn không được trùng nhau.',
        ]);

        try {
            $booking = DB::transaction(function () use (
                $validated,
                $showtime,
                $request,
                $priceCalculator,
                $singleSeatRule
            ) {
                $lockedShowtime = Showtime::whereKey($showtime->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Khóa phòng và phim để admin không đổi định dạng giữa lúc đang đặt vé.
                Room::whereKey($lockedShowtime->room_id)->lockForUpdate()->firstOrFail();
                Movie::whereKey($lockedShowtime->movie_id)->lockForUpdate()->firstOrFail();
                $lockedShowtime->load(['movie.format', 'movie.formats', 'room.cinema', 'room.format', 'room.formats', 'format']);
                if ($message = ShowtimeRules::unavailableMessage($lockedShowtime)) {
                    throw ValidationException::withMessages(['seats' => $message]);
                }

                $this->expirePendingHolds();

                $activeHold = $this->activeHold($request->user()->id, $lockedShowtime->id, lock: true);

                if (! $activeHold && $this->otherActiveHoldCount($request->user()->id) >= Booking::MAX_ACTIVE_HOLDS_PER_USER) {
                    throw ValidationException::withMessages([
                        'seats' => 'Bạn đang giữ quá nhiều đơn chưa thanh toán. Vui lòng thanh toán hoặc hủy bớt trước khi đặt thêm.',
                    ]);
                }

                $seats = Seat::whereIn('id', $validated['seats'])
                    ->where('room_id', $lockedShowtime->room_id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get();

                if ($seats->count() !== count($validated['seats'])) {
                    throw ValidationException::withMessages([
                        'seats' => 'Có ghế không hợp lệ hoặc không thuộc phòng chiếu này.',
                    ]);
                }

                if ($seats->contains(fn (Seat $seat) => ! $seat->is_active)) {
                    throw ValidationException::withMessages([
                        'seats' => 'Một hoặc nhiều ghế đã bị khóa hoặc hỏng.',
                    ]);
                }

                $requestedSeatIds = array_map('intval', $validated['seats']);
                $requestedSeatIdsSorted = $requestedSeatIds;
                sort($requestedSeatIdsSorted);
                $heldSeatIds = $activeHold
                    ? $activeHold->bookingSeats()->pluck('seat_id')->map(fn ($id) => (int) $id)->all()
                    : [];
                sort($heldSeatIds);

                if ($activeHold && $heldSeatIds !== $requestedSeatIdsSorted) {
                    throw ValidationException::withMessages([
                        'seats' => 'Ghế đang giữ đã thay đổi ở phiên khác. Vui lòng tải lại sơ đồ ghế và xác nhận lại.',
                    ]);
                }

                $occupiedSeatIds = $this->occupiedSeatIds($lockedShowtime->id, $activeHold?->id);
                if (array_intersect($requestedSeatIds, $occupiedSeatIds) !== []) {
                    throw ValidationException::withMessages([
                        'seats' => 'Một hoặc nhiều ghế vừa được người khác đặt. Vui lòng chọn lại.',
                    ]);
                }

                $roomSeats = Seat::where('room_id', $lockedShowtime->room_id)
                    ->orderBy('row_number')
                    ->orderBy('seat_number')
                    ->get();
                $orphans = $singleSeatRule->orphanedSeatIds($roomSeats, $occupiedSeatIds, $validated['seats']);
                if ($orphans !== []) {
                    $labels = $roomSeats->whereIn('id', $orphans)
                        ->map(fn (Seat $seat) => $seat->seat_code ?: chr(64 + (int) $seat->row_number).$seat->seat_number)
                        ->implode(', ');
                    throw ValidationException::withMessages([
                        'seats' => "Cách chọn này bỏ trống ghế lẻ {$labels}. Vui lòng chọn thêm ghế đó hoặc chọn các ghế sát nhau.",
                    ]);
                }

                $bookingCode = Booking::generateBookingCode();
                $seatPrices = $priceCalculator->pricesForSeats($lockedShowtime, $seats);
                if ($activeHold) {
                    $booking = $activeHold;
                    $this->applyKeptTicketTypes($booking);
                } else {
                    $booking = Booking::create([
                        'user_id' => $request->user()->id,
                        'showtime_id' => $lockedShowtime->id,
                        'booking_code' => $bookingCode,
                        'total_amount' => $seatPrices->sum(),
                        'status' => 'pending',
                        'payment_status' => 'pending',
                        'hold_expires_at' => now()->addMinutes((int) config('cinema.hold_minutes', 10)),
                        'qr_code' => Booking::generateQrSvg($bookingCode),
                        'ticket_status' => 'available',
                    ]);

                    foreach ($seats as $seat) {
                        BookingSeat::create([
                            'booking_id' => $booking->id,
                            'showtime_id' => $lockedShowtime->id,
                            'seat_id' => $seat->id,
                            'price' => $seatPrices[$seat->id],
                            'ticket_code' => BookingSeat::generateTicketCode(),
                        ]);
                    }
                }

                return $booking;
            }, 3);

            return redirect()
                ->route('bookings.payment', $booking)
                ->with('success', 'Bạn đã tạo đơn đặt vé. Vui lòng thanh toán để xác nhận vé.');
        } catch (QueryException $exception) {
            if (in_array($exception->getCode(), ['23000', '23505'], true)) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'seats' => 'Ghế vừa được đặt bởi người khác. Vui lòng chọn ghế khác.',
                    ]);
            }

            throw $exception;
        }
    }

    public function payment(Booking $booking)
    {
        abort_unless($booking->user_id === auth()->id(), 403);

        $booking = DB::transaction(function () use ($booking) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->releaser->expireLockedHold($lockedBooking);

            return $lockedBooking->fresh();
        }, 3);

        if ($booking->status !== 'pending') {
            $redirect = redirect()->route('bookings.show', $booking);

            return $booking->payment_status === 'timeout'
                ? $redirect->withErrors(['payment' => 'Thời gian giữ ghế đã hết. Vui lòng đặt lại ghế.'])
                : $redirect;
        }

        $booking->load([
            'showtime.movie',
            'showtime.format',
            'showtime.room.cinema',
            'showtime.room.format',
            'bookingSeats.seat',
            'promotion',
        ]);
        // Voucher cá nhân còn dùng được (đổi từ điểm thành viên).
        $myVouchers = \App\Models\Promotion::query()
            ->where('owner_user_id', auth()->id())
            ->where('is_active', true)
            ->whereColumn('usage_count', '<', 'usage_limit')
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('id')
            ->limit(5)
            ->get();
        $concessionOrder = $booking->concessionOrders()
            ->where('status', 'pending')
            ->with('items')
            ->latest('id')
            ->first();
        $concessionProducts = ConcessionProduct::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();
        $holdRemainingSeconds = $this->remainingHoldSeconds($booking);
        $ticketTypes = app(\App\Services\TicketTypePricing::class);
        $activeSeats = $booking->bookingSeats->whereNull('released_at')->map->seat->filter()->values();
        $ticketChoices = $ticketTypes->offersFor($booking->showtime) === []
            ? []
            : $ticketTypes->choicesForSeats($booking->showtime, $activeSeats);

        $mockPaymentEnabled = $this->mockPaymentEnabled();
        $paymentGateways = app(PaymentService::class)->gatewaysFor(auth()->user());

        return view('bookings.payment', compact(
            'booking',
            'concessionOrder',
            'concessionProducts',
            'mockPaymentEnabled',
            'paymentGateways',
            'holdRemainingSeconds',
            'myVouchers',
            'ticketChoices'
        ));
    }

    public function cancel(Booking $booking, BookingCancellationService $cancellation)
    {
        abort_unless($booking->user_id === auth()->id(), 403);

        $outcome = $cancellation->cancel($booking, auth()->user(), 'Khách tự hủy đơn.');

        return redirect()->route('bookings.show', $booking)->with(
            'success',
            $outcome === BookingCancellationService::OUTCOME_REFUNDED
                ? 'Đã hủy vé và hoàn tiền về phương thức thanh toán ban đầu.'
                : 'Đã hủy đơn và giải phóng các ghế đang giữ.'
        );
    }

    /**
     * Có hai cách thanh toán:
     * - Gửi "gateway": tạo giao dịch qua PaymentService rồi chuyển sang cổng (QR chuyển khoản / MoMo / VNPay).
     *   Kết quả chỉ được ghi nhận khi cổng gọi lại có chữ ký hợp lệ.
     * - Không gửi "gateway": thanh toán mô phỏng tức thì, chỉ cho nhân viên/quản trị ở môi trường local/testing.
     */
    public function processPayment(
        Request $request,
        Booking $booking,
        PaymentService $payments,
        BookingConfirmationService $confirmation
    ) {
        abort_unless($booking->user_id === auth()->id(), 403);

        if ($booking->status === 'pending' && ($missing = $booking->seatsMissingProof()) !== []) {
            return redirect()->route('bookings.payment', $booking)->withErrors([
                'payment' => 'Ghế '.implode(', ', $missing).' là vé học sinh, sinh viên: hãy tải ảnh thẻ học sinh, sinh viên hoặc căn cước ở mục "Loại vé" trước khi thanh toán, hoặc đổi sang vé người lớn.',
            ]);
        }

        if ($booking->status === 'pending' && ($lockedSeats = $booking->lockedHeldSeatCodes()) !== []) {
            return redirect()->route('bookings.payment', $booking)->withErrors([
                'payment' => 'Ghế '.implode(', ', $lockedSeats).' vừa được rạp tạm khóa (đang sửa chữa) nên không bán được. Vui lòng hủy đơn này và chọn ghế khác.',
            ]);
        }

        if ($request->boolean('confirm_free')) {
            return $this->confirmFreeBooking($booking, $payments, $confirmation);
        }

        if ($request->filled('gateway') || $request->filled('method')) {
            return $this->startGatewayPayment($request, $booking, $payments);
        }

        abort_unless($this->mockPaymentEnabled(), 403, 'Thanh toán mô phỏng không được bật trong môi trường này.');

        $request->validate([
            'payment_result' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'payment_method' => ['sometimes', 'required', Rule::in([self::MOCK_PAYMENT_METHOD])],
        ]);

        $error = DB::transaction(function () use ($booking, $confirmation) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->isPaid()) {
                return null;
            }

            if ($lockedBooking->status !== 'pending' || $lockedBooking->payment_status === 'paid') {
                return 'Đơn vé đã bị hủy hoặc giao dịch đã được xử lý.';
            }

            if ($this->releaser->expireLockedHold($lockedBooking)) {
                return 'Thời gian giữ ghế đã hết. Vui lòng đặt lại ghế.';
            }

            $reference = $lockedBooking->payment_reference
                ?: 'YF-REF-'.strtoupper(\Illuminate\Support\Str::random(12));
            $confirmation->confirmPaid($lockedBooking, self::MOCK_PAYMENT_METHOD, $reference);

            return null;
        }, 3);

        $redirect = redirect()->route('bookings.show', $booking);

        return $error
            ? $redirect->withErrors(['payment' => $error])
            : $redirect->with('success', 'Thanh toán thành công. Vé đã được xác nhận và điểm tích lũy đã được cập nhật.');
    }

    /** Đơn 0 đ (mã giảm giá trừ hết): xác nhận luôn, không tạo giao dịch chuyển khoản 0 đ. */
    private function confirmFreeBooking(Booking $booking, PaymentService $payments, BookingConfirmationService $confirmation)
    {
        $error = DB::transaction(function () use ($booking, $payments, $confirmation) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->isPaid()) {
                return null;
            }
            if ($locked->status !== 'pending' || $locked->payment_status === 'paid') {
                return 'Đơn vé đã bị hủy hoặc giao dịch đã được xử lý.';
            }
            if ($this->releaser->expireLockedHold($locked)) {
                return 'Thời gian giữ ghế đã hết. Vui lòng đặt lại ghế.';
            }
            if ($payments->payableAmount($locked) > 0) {
                return 'Đơn này còn tiền phải trả. Hãy chọn cách thanh toán.';
            }

            // Giao dịch chuyển khoản đang chờ (tạo trước khi áp mã) không còn cần nữa.
            $this->releaser->closePendingPayments(\App\Models\Payment::query()->where('booking_id', $locked->id));
            $confirmation->confirmPaid($locked, 'free', 'YF-FREE-'.strtoupper(\Illuminate\Support\Str::random(10)));

            return null;
        }, 3);

        $redirect = redirect()->route('bookings.show', $booking);

        return $error
            ? $redirect->withErrors(['payment' => $error])
            : $redirect->with('success', 'Đơn 0 đ đã được xác nhận. Vé của bạn đã sẵn sàng.');
    }

    private function startGatewayPayment(Request $request, Booking $booking, PaymentService $payments)
    {
        $gatewayNames = array_column($payments->gatewaysFor($request->user()), 'name');
        $validated = $request->validate([
            'payment_result' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'gateway' => ['required', 'string', Rule::in($gatewayNames)],
            'method' => ['nullable', 'string', 'max:40'],
        ], [
            'gateway.required' => 'Vui lòng chọn cổng thanh toán.',
            'gateway.in' => 'Cổng thanh toán không khả dụng.',
        ]);

        $methods = config("payment.gateways.{$validated['gateway']}.methods", []);
        $method = $validated['method'] ?? array_key_first($methods);
        if ($method !== null && ! array_key_exists($method, $methods)) {
            throw ValidationException::withMessages(['method' => 'Phương thức thanh toán không hợp lệ.']);
        }

        $payment = $payments->initiate($booking, $validated['gateway'], $method);

        try {
            return redirect()->away($payments->checkoutUrl($payment));
        } catch (\RuntimeException $exception) {
            report($exception);
            $label = config("payment.gateways.{$validated['gateway']}.label", 'thanh toán');

            return redirect()->route('bookings.payment', $booking)->withErrors([
                'payment' => $label.' đang bận nên chưa mở được trang thanh toán. Vui lòng bấm lại sau vài giây hoặc chọn cách thanh toán khác.',
            ]);
        }
    }

    public function resendConfirmationEmail(Booking $booking, ConfirmationMailer $mailer)
    {
        abort_unless($booking->user_id === auth()->id(), 403);

        if (! $booking->isPaid()) {
            return redirect()->route('bookings.show', $booking)
                ->withErrors(['email' => 'Chỉ có thể gửi lại email cho đơn đã thanh toán thành công.']);
        }

        $log = $mailer->queueBookingConfirmation($booking, EmailLog::TRIGGER_RESEND, auth()->user());
        if (! $log) {
            return redirect()->route('bookings.show', $booking)
                ->withErrors(['email' => 'Tài khoản chưa có email hợp lệ để gửi xác nhận.']);
        }

        return redirect()->route('bookings.show', $booking)
            ->with('success', $log->fresh()->status === EmailLog::STATUS_FAILED
                ? 'Chưa gửi được email. Hệ thống đã ghi nhận lỗi, vui lòng thử lại sau.'
                : 'Đã gửi yêu cầu gửi lại email xác nhận đến '.$log->recipient.'.');
    }

    /** Nút "Thanh toán mô phỏng" chỉ cho nhân viên/quản trị thử trên máy, khách hàng không bao giờ thấy. */
    private function mockPaymentEnabled(): bool
    {
        return app()->environment(['local', 'testing']) && PaymentService::mockAllowedFor(auth()->user());
    }

    public function ticketPdf(Booking $booking, \App\Services\Ticket\TicketPdfService $pdf)
    {
        abort_unless($booking->user_id === auth()->id(), 403);
        abort_unless($booking->isPaid(), 404);

        return $pdf->download($booking);
    }

    /** Tệp lịch (.ics) để khách thêm suất chiếu vào lịch điện thoại. */
    public function calendar(Booking $booking, \App\Services\Ticket\CalendarInvite $invite)
    {
        abort_unless($booking->user_id === auth()->id(), 403);
        abort_unless($booking->isPaid(), 404);

        return response($invite->ics($booking), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$invite->filename($booking).'"',
        ]);
    }

    public function show(Booking $booking)
    {
        abort_unless(
            $booking->user_id === auth()->id(),
            403
        );

        $this->expirePendingHolds();
        $booking->refresh();
        $booking->load([
            'showtime.movie',
            'showtime.format',
            'showtime.room.cinema',
            'showtime.room.format',
            'bookingSeats.seat',
            'concessionOrders.items',
            'emailLogs' => fn ($query) => $query->latest('id')->limit(5),
        ]);
        $holdRemainingSeconds = $booking->status === 'pending'
            ? $this->remainingHoldSeconds($booking)
            : 0;

        $pendingOnlinePayment = $booking->status === 'pending'
            ? $booking->payments()
                ->where('status', \App\Models\Payment::STATUS_PENDING)
                ->where('gateway', '!=', 'mock')
                ->latest('id')
                ->first()
            : null;

        return view('bookings.show', compact('booking', 'holdRemainingSeconds', 'pendingOnlinePayment'));
    }

    private function expirePendingHolds(): void
    {
        $this->releaser->releaseExpiredHolds();
    }

    private function otherActiveHoldCount(int $userId): int
    {
        // Đếm mọi đơn đang chiếm ghế, kể cả đơn đã hết đồng hồ giữ ghế nhưng còn chờ chuyển khoản,
        // để không lách được giới hạn số suất giữ ghế cùng lúc.
        return Booking::query()
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->occupyingSeats()
            ->count();
    }

    /**
     * Tính lại tiền theo loại vé khách đã chọn cho từng ghế. Bỏ ghế người lớn mà chỉ còn vé trẻ em,
     * hoặc loại vé không còn áp dụng, thì ghế đó trở về vé người lớn để khách chọn lại.
     */
    private function applyKeptTicketTypes(Booking $booking): void
    {
        $pricing = app(TicketTypePricing::class);
        $booking->unsetRelation('bookingSeats')->load(['showtime.movie', 'bookingSeats.seat']);
        $choices = $pricing->choicesForSeats($booking->showtime, $booking->bookingSeats->pluck('seat')->filter()->values());
        $types = $booking->bookingSeats
            ->mapWithKeys(fn (BookingSeat $bookingSeat) => [
                $bookingSeat->seat_id => isset($choices[$bookingSeat->seat_id][$bookingSeat->ticket_type])
                    ? $bookingSeat->ticket_type
                    : TicketTypePricing::ADULT,
            ])
            ->all();
        if (array_unique(array_values($types)) === [TicketTypePricing::CHILD]) {
            $types = [];
        }
        $pricing->applyToBooking($booking, $types);
    }

    private function activeHold(int $userId, int $showtimeId, bool $lock = false): ?Booking
    {
        return Booking::query()
            ->where('user_id', $userId)
            ->where('showtime_id', $showtimeId)
            ->activeHolds()
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->latest('id')
            ->first();
    }

    private function occupiedSeatIds(int $showtimeId, ?int $exceptBookingId = null): array
    {
        return app(SeatOccupancy::class)->occupiedSeatIds($showtimeId, $exceptBookingId);
    }

    private function holdPayload(?Booking $booking): ?array
    {
        if (! $booking || ! $booking->hold_expires_at) {
            return null;
        }

        return [
            'expires_at' => $booking->hold_expires_at->toIso8601String(),
            'remaining_seconds' => $this->remainingHoldSeconds($booking),
        ];
    }

    private function remainingHoldSeconds(Booking $booking): int
    {
        if (! $booking->hold_expires_at) {
            return 0;
        }

        return max(0, $booking->hold_expires_at->getTimestamp() - now()->getTimestamp());
    }
}
