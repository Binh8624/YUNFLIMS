<?php

namespace App\Http\Controllers;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use App\Services\ShowtimeRules;
use App\Services\SingleSeatRule;
use App\Services\TicketPriceCalculator;
use App\Support\MovieGenres;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    private const MOCK_PAYMENT_METHOD = 'mock_test';

    public function index(Request $request)
    {
        $this->expirePendingHolds();

        $cities = Cinema::query()
            ->where('is_active', true)
            ->whereNotNull('city')
            ->where('city', '<>', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');
        $formats = Format::query()
            ->where('is_active', true)
            ->whereIn('slug', ['2d', '3d', 'imax'])
            ->orderBy('id')
            ->get();
        $genres = MovieGenres::options(
            Movie::query()
                ->whereIn('status', ['now_showing', 'coming_soon'])
                ->where('age_rating', '<>', 'C')
                ->pluck('genre')
        );

        $filters = $request->validate([
            'city' => ['nullable', 'string', Rule::in($cities->all())],
            'cinema_id' => ['nullable', 'integer', Rule::exists('cinemas', 'id')->where('is_active', true)],
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'search' => ['nullable', 'string', 'max:100'],
            'genre' => ['nullable', 'string', Rule::in($genres)],
            'format' => ['nullable', 'string', Rule::in($formats->pluck('slug')->all())],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
        ]);
        if (! empty($filters['city']) && ! empty($filters['cinema_id'])
            && ! Cinema::query()->whereKey($filters['cinema_id'])->where('city', $filters['city'])->exists()) {
            throw ValidationException::withMessages([
                'cinema_id' => 'Rạp đã chọn không thuộc thành phố được lọc.',
            ]);
        }

        $baseQuery = $this->customerScheduleQuery($filters);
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
                    ->whereHas('booking', fn ($booking) => $booking
                        ->where('status', 'confirmed')
                        ->orWhere(fn ($booking) => $booking
                            ->where('status', 'pending')
                            ->where('hold_expires_at', '>', now())),
                    ),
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
            ? $this->customerScheduleQuery(['movie_id' => $selectedMovie->getKey()])->exists()
            : false;

        return view('bookings.index', compact(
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

    private function customerScheduleQuery(array $filters): Builder
    {
        return Showtime::query()
            ->where('status', 'scheduled')
            ->where('starts_at', '>', now())
            ->where('ends_at', '>', now())
            ->whereHas('movie', function ($movie) use ($filters) {
                $movie->whereIn('status', ['now_showing', 'coming_soon'])
                    ->where('age_rating', '<>', 'C')
                    ->when(
                        ! empty($filters['search']),
                        fn ($movie) => $movie->where('title', 'like', '%'.trim($filters['search']).'%')
                    )
                    ->when(
                        ! empty($filters['movie_id']),
                        fn ($movie) => $movie->whereKey($filters['movie_id'])
                    )
                    ->when(
                        ! empty($filters['genre']),
                        fn ($movie) => MovieGenres::applyFilter($movie, $filters['genre'])
                    )
                    ->whereColumn('movies.format_id', 'showtimes.format_id');
            })
            ->whereHas('format', function ($format) use ($filters) {
                $format->where('is_active', true)
                    ->when(
                        ! empty($filters['format']),
                        fn ($format) => $format->where('slug', $filters['format'])
                    );
            })
            ->whereHas('room', function ($room) use ($filters) {
                $room->where('is_active', true)
                    ->whereColumn('rooms.format_id', 'showtimes.format_id')
                    ->whereHas('cinema', function ($cinema) use ($filters) {
                        $cinema->where('is_active', true)
                            ->when(
                                ! empty($filters['city']),
                                fn ($cinema) => $cinema->where('city', $filters['city'])
                            )
                            ->when(
                                ! empty($filters['cinema_id']),
                                fn ($cinema) => $cinema->whereKey($filters['cinema_id'])
                            );
                    });
            });
    }

    public function history(Request $request)
    {
        $this->expirePendingHolds();

        $filters = $request->validate([
            'status' => ['nullable', 'in:upcoming,used,cancelled,pending'],
        ]);
        $query = auth()->user()
            ->bookings()
            ->with([
                'showtime.movie',
                'showtime.room.cinema',
                'bookingSeats.seat',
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

        return view('bookings.history', compact('bookings'));
    }

    public function selectSeats(Showtime $showtime)
    {
        $this->expirePendingHolds();
        $showtime->load(['movie.format', 'room.cinema', 'room.format', 'format']);

        abort_unless(
            $showtime->status === 'scheduled'
            && $showtime->starts_at->isFuture(),
            404
        );
        abort_unless(
            $showtime->format?->is_active
            && $showtime->movie->status !== 'inactive'
            && $showtime->movie->age_rating !== 'C'
            && $showtime->room->is_active
            && $showtime->room->cinema?->is_active
            && ShowtimeRules::supportsFormat(
                [(int) $showtime->movie->format_id],
                [(int) $showtime->room->format_id],
                (int) $showtime->format_id
            ),
            404
        );

        $seats = Seat::where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get();
        $activeHold = Booking::query()
            ->where('user_id', auth()->id())
            ->where('showtime_id', $showtime->id)
            ->where('status', 'pending')
            ->where('hold_expires_at', '>', now())
            ->latest('id')
            ->first();
        $ownHeldSeatIds = $activeHold
            ? $activeHold->bookingSeats()->pluck('seat_id')->map(fn ($id) => (int) $id)->all()
            : [];

        $bookedSeatIds = BookingSeat::where('showtime_id', $showtime->id)
            ->whereHas('booking', function ($query) {
                $query->where('status', 'confirmed');
            })
            ->pluck('seat_id')
            ->all();
        $heldSeatIds = BookingSeat::where('showtime_id', $showtime->id)
            ->whereHas('booking', fn ($query) => $query
                ->where('status', 'pending')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '>', now()))
            ->when($activeHold, fn ($query) => $query->where('booking_id', '!=', $activeHold->id))
            ->whereNotIn('seat_id', $bookedSeatIds)
            ->pluck('seat_id')
            ->all();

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

        $result = DB::transaction(function () use ($validated, $showtime, $request) {
            $lockedShowtime = Showtime::whereKey($showtime->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedShowtime->load(['movie.format', 'room.cinema', 'room.format', 'format']);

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
            $activeHold = Booking::query()
                ->where('user_id', $request->user()->id)
                ->where('showtime_id', $lockedShowtime->id)
                ->where('status', 'pending')
                ->where('hold_expires_at', '>', now())
                ->lockForUpdate()
                ->latest('id')
                ->first();
            $selectedIds = array_map('intval', $validated['seats']);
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

            $occupiedSeatIds = $this->occupiedSeatIds($lockedShowtime->id, $activeHold?->id);
            $unavailableIds = array_values(array_intersect($selectedIds, $occupiedSeatIds));
            if ($unavailableIds !== []) {
                $bookedIds = BookingSeat::where('showtime_id', $lockedShowtime->id)
                    ->whereIn('seat_id', $unavailableIds)
                    ->whereHas('booking', fn ($query) => $query->where('status', 'confirmed'))
                    ->pluck('seat_id')
                    ->all();
                $unavailableSeats = [];
                foreach ($unavailableIds as $seatId) {
                    $unavailableSeats[$seatId] = in_array($seatId, $bookedIds, false) ? 'booked' : 'held';
                }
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
                    'hold_expires_at' => now()->addMinutes((int) config('cinema.hold_minutes', 5)),
                    'qr_code' => Booking::generateQrSvg($bookingCode),
                    'ticket_status' => 'available',
                ]);
            }

            if ($activeHold) {
                $activeHold->bookingSeats()->delete();
                foreach ($selectedSeats as $seat) {
                    BookingSeat::create([
                        'booking_id' => $activeHold->id,
                        'showtime_id' => $lockedShowtime->id,
                        'seat_id' => $seat->id,
                        'price' => $seatPrices[$seat->id],
                        'ticket_code' => BookingSeat::generateTicketCode(),
                    ]);
                }
            }

            return [
                'valid' => true,
                'message' => null,
                'unavailableSeats' => [],
                'isolatedSeatIds' => [],
                'hold' => $this->holdPayload($activeHold),
            ];
        });

        return response()->json($result);
    }

    public function seatStatus(Showtime $showtime): JsonResponse
    {
        $showtime->load(['movie.format', 'room.cinema', 'room.format', 'format']);
        if ($message = $this->showtimeUnavailableMessage($showtime)) {
            return response()->json([
                'valid' => false,
                'message' => $message,
            ], 409);
        }

        $this->expirePendingHolds();
        $activeHold = Booking::query()
            ->where('user_id', auth()->id())
            ->where('showtime_id', $showtime->id)
            ->where('status', 'pending')
            ->where('hold_expires_at', '>', now())
            ->latest('id')
            ->first();
        $occupied = BookingSeat::query()
            ->where('showtime_id', $showtime->id)
            ->whereHas('booking', function ($query) use ($activeHold) {
                $query->where(function ($query) {
                    $query->where('status', 'confirmed')
                        ->orWhere(function ($query) {
                            $query->where('status', 'pending')
                                ->whereNotNull('hold_expires_at')
                                ->where('hold_expires_at', '>', now());
                        });
                })->when(
                    $activeHold,
                    fn ($query) => $query->where('bookings.id', '!=', $activeHold->id)
                );
            })
            ->with('booking:id,status')
            ->get(['seat_id', 'booking_id'])
            ->mapWithKeys(fn (BookingSeat $bookingSeat) => [
                $bookingSeat->seat_id => $bookingSeat->booking->status === 'confirmed'
                    ? 'booked'
                    : 'held',
            ]);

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
        if (
            $showtime->status !== 'scheduled'
            || $showtime->starts_at->lte(now())
            || $showtime->ends_at->lte(now())
        ) {
            return 'Suất chiếu đã bắt đầu hoặc ngừng bán.';
        }

        if (
            ! $showtime->format?->is_active
            || $showtime->movie->status === 'inactive'
            || $showtime->movie->age_rating === 'C'
            || ! $showtime->room->is_active
            || ! $showtime->room->cinema?->is_active
            || ! ShowtimeRules::supportsFormat(
                [(int) $showtime->movie->format_id],
                [(int) $showtime->room->format_id],
                (int) $showtime->format_id
            )
        ) {
            return 'Suất chiếu này không còn mở bán.';
        }

        return null;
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

                if (
                    $lockedShowtime->status !== 'scheduled'
                    || $lockedShowtime->starts_at->lte(now())
                    || $lockedShowtime->ends_at->lte(now())
                ) {
                    throw ValidationException::withMessages([
                        'seats' => 'Suất chiếu này không còn nhận đặt vé.',
                    ]);
                }

                $room = Room::whereKey($lockedShowtime->room_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $movie = Movie::whereKey($lockedShowtime->movie_id)
                    ->lockForUpdate()
                    ->firstOrFail()
                    ->load('format');
                $lockedShowtime->load('format');
                $room->load(['cinema', 'format']);
                if (
                    ! $room->is_active
                    || ! $room->cinema?->is_active
                    || ! $lockedShowtime->format?->is_active
                    || $movie->status === 'inactive'
                    || $movie->age_rating === 'C'
                    || ! ShowtimeRules::supportsFormat(
                        [(int) $movie->format_id],
                        [(int) $room->format_id],
                        (int) $lockedShowtime->format_id
                    )
                ) {
                    throw ValidationException::withMessages([
                        'seats' => 'Suất chiếu không còn hợp lệ hoặc phòng không hỗ trợ định dạng này.',
                    ]);
                }

                $this->expirePendingHolds();

                $activeHold = Booking::query()
                    ->where('user_id', $request->user()->id)
                    ->where('showtime_id', $lockedShowtime->id)
                    ->where('status', 'pending')
                    ->where('hold_expires_at', '>', now())
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();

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
                if ($singleSeatRule->leavesSingleSeat($roomSeats, $occupiedSeatIds, $validated['seats'])) {
                    throw ValidationException::withMessages([
                        'seats' => 'Không thể đặt các vị trí đã chọn vì sẽ để lại một ghế trống duy nhất. Vui lòng chọn vị trí khác.',
                    ]);
                }

                $bookingCode = Booking::generateBookingCode();
                $seatPrices = $priceCalculator->pricesForSeats($lockedShowtime, $seats);
                if ($activeHold) {
                    $booking = $activeHold;
                    $booking->update(['total_amount' => $seatPrices->sum()]);
                } else {
                    $booking = Booking::create([
                        'user_id' => $request->user()->id,
                        'showtime_id' => $lockedShowtime->id,
                        'booking_code' => $bookingCode,
                        'total_amount' => $seatPrices->sum(),
                        'status' => 'pending',
                        'payment_status' => 'pending',
                        'hold_expires_at' => now()->addMinutes((int) config('cinema.hold_minutes', 5)),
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
            });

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

            if (
                $lockedBooking->status === 'pending'
                && (! $lockedBooking->hold_expires_at || $lockedBooking->hold_expires_at->lte(now()))
            ) {
                $lockedBooking->update([
                    'status' => 'cancelled',
                    'payment_status' => 'timeout',
                    'ticket_status' => 'cancelled',
                ]);
                $lockedBooking->bookingSeats()->update(['ticket_status' => 'cancelled']);
                ConcessionOrder::query()
                    ->where('booking_id', $lockedBooking->id)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'cancelled',
                        'fulfillment_status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancellation_reason' => 'Booking đã hết thời gian giữ ghế.',
                    ]);
            }

            return $lockedBooking->fresh();
        });

        if ($booking->status !== 'pending') {
            $redirect = redirect()->route('bookings.show', $booking);

            return $booking->payment_status === 'timeout'
                ? $redirect->withErrors(['payment' => 'Thời gian giữ ghế đã hết. Vui lòng đặt lại ghế.'])
                : $redirect;
        }

        $booking->load([
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
        ]);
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

        $mockPaymentEnabled = $this->mockPaymentEnabled();
        $onlineGateways = collect(app(PaymentService::class)->enabledGateways())
            ->reject(fn (array $gateway) => $gateway['name'] === 'mock')
            ->values()
            ->all();

        return view('bookings.payment', compact(
            'booking',
            'concessionOrder',
            'concessionProducts',
            'mockPaymentEnabled',
            'onlineGateways',
            'holdRemainingSeconds'
        ));
    }

    public function initiatePayment(Request $request, Booking $booking, string $gateway)
    {
        abort_unless($booking->user_id === auth()->id(), 403);

        $paymentService = app(PaymentService::class);
        $enabled = array_column($paymentService->enabledGateways(), 'name');
        abort_unless(in_array($gateway, $enabled, true), 404);

        $data = $request->validate([
            'method' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $payment = $paymentService->initiate($booking, $gateway, $data['method'] ?? null);
            $url = $paymentService->gateway($gateway)->createPaymentUrl($payment);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        } catch (\Throwable $exception) {
            if (isset($payment) && $payment instanceof Payment && $payment->status === Payment::STATUS_PENDING) {
                $payment->update([
                    'status' => Payment::STATUS_FAILED,
                    'gateway_response' => ['error' => $exception->getMessage()],
                ]);
            }

            report($exception);

            return back()->withErrors([
                'payment' => 'Không thể khởi tạo thanh toán qua ' . $gateway . '. Vui lòng thử lại.',
            ]);
        }

        return redirect()->away($url);
    }

    public function cancel(Booking $booking)
    {
        $user = auth()->user();

        abort_unless($booking->user_id === $user->id, 403);

        $booking->refresh();

        if ($booking->status === 'confirmed' && $booking->payment_status === 'paid') {
            $this->ensureRefundablePayment($booking);

            try {
                app(RefundService::class)->request(
                    $booking->fresh(['showtime']),
                    $user,
                    'Khách hàng hủy vé và yêu cầu hoàn tiền.'
                );
            } catch (ValidationException $exception) {
                return redirect()->route('bookings.show', $booking)
                    ->withErrors($exception->errors());
            }

            return redirect()->route('bookings.show', $booking->fresh())
                ->with('success', 'Đã hủy vé, hoàn tiền và giải phóng ghế.');
        }

        $cancelled = DB::transaction(function () use ($booking) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status === 'pending') {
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
                        'cancelled_at' => now(),
                        'cancellation_reason' => 'Booking đã bị hủy.',
                    ]);

                return true;
            }

            return false;
        });

        if (! $cancelled) {
            return redirect()->route('bookings.show', $booking)
                ->withErrors(['booking' => 'Chỉ có thể hủy đơn đang chờ thanh toán hoặc đơn đã thanh toán còn trong thời hạn hoàn tiền.']);
        }

        return redirect()->route('bookings.show', $booking)
            ->with('success', 'Đã hủy đơn và giải phóng các ghế đang giữ.');
    }

    /**
     * Bổ sung bản ghi thanh toán cho các đơn cũ đã đánh dấu paid nhưng chưa có Payment
     * (ví dụ đơn thanh toán mô phỏng trước khi bản sửa này được áp dụng), để luồng hoàn tiền hoạt động.
     */
    private function ensureRefundablePayment(Booking $booking): void
    {
        if (Payment::query()
            ->where('booking_id', $booking->id)
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->exists()) {
            return;
        }

        DB::transaction(function () use ($booking) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (Payment::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('status', Payment::STATUS_SUCCEEDED)
                ->exists()) {
                return;
            }

            Payment::create([
                'booking_id' => $lockedBooking->id,
                'gateway' => 'mock',
                'method' => $lockedBooking->payment_method ?: self::MOCK_PAYMENT_METHOD,
                'order_ref' => 'YF-LEGACY-' . $lockedBooking->id . '-' . strtoupper(Str::random(8)),
                'transaction_code' => 'LEGACY-' . strtoupper(Str::random(10)),
                'amount' => $lockedBooking->total_amount,
                'currency' => 'VND',
                'status' => Payment::STATUS_SUCCEEDED,
                'idempotency_key' => (string) Str::uuid(),
                'request_payload' => [
                    'booking_code' => $lockedBooking->booking_code,
                    'legacy_backfill' => true,
                ],
                'paid_at' => $lockedBooking->paid_at ?? now(),
            ]);

            if ((int) $lockedBooking->points_earned === 0) {
                $lockedBooking->update([
                    'points_earned' => max(10, (int) round((float) $lockedBooking->total_amount / 10000)),
                ]);
            }
        });
    }

    public function processPayment(Request $request, Booking $booking)
    {
        abort_unless($this->mockPaymentEnabled(), 403, 'Thanh toán mô phỏng không được bật trong môi trường này.');
        abort_unless($booking->user_id === auth()->id(), 403);

        $request->validate([
            'payment_result' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'payment_method' => ['sometimes', 'required', Rule::in([self::MOCK_PAYMENT_METHOD])],
        ]);

        $processingResult = DB::transaction(function () use ($booking) {
            $lockedBooking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBooking->status === 'confirmed' && $lockedBooking->payment_status === 'paid') {
                return [
                    'redirect' => route('bookings.show', $lockedBooking),
                    'with' => ['success' => 'Booking này đã được thanh toán trước đó.'],
                ];
            }

            if ($lockedBooking->status !== 'pending' || $lockedBooking->payment_status === 'paid') {
                return [
                    'redirect' => route('bookings.show', $lockedBooking),
                    'with' => ['errors' => ['payment' => 'Booking đã bị hủy hoặc giao dịch đã được xử lý.']],
                ];
            }

            if (! $lockedBooking->hold_expires_at || $lockedBooking->hold_expires_at->lte(now())) {
                $lockedBooking->update([
                    'status' => 'cancelled',
                    'payment_status' => 'timeout',
                    'ticket_status' => 'cancelled',
                ]);
                $lockedBooking->bookingSeats()->update(['ticket_status' => 'cancelled']);
                ConcessionOrder::query()
                    ->where('booking_id', $lockedBooking->id)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'cancelled',
                        'fulfillment_status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancellation_reason' => 'Booking đã hết thời gian giữ ghế.',
                    ]);

                return [
                    'redirect' => route('bookings.show', $lockedBooking),
                    'with' => ['errors' => ['payment' => 'Thời gian giữ ghế đã hết. Vui lòng đặt lại ghế.']],
                ];
            }

            try {
                app(PaymentService::class)->completeMockPayment($lockedBooking, self::MOCK_PAYMENT_METHOD);
            } catch (ValidationException $exception) {
                return [
                    'redirect' => route('bookings.show', $lockedBooking),
                    'with' => ['errors' => $exception->errors()],
                ];
            }

            return [
                'redirect' => route('bookings.show', $lockedBooking),
                'with' => ['success' => 'Thanh toán mô phỏng thành công. Vé đã được xác nhận và điểm tích lũy đã được cập nhật.'],
                'send_confirmation' => true,
            ];
        });

        if (isset($processingResult['with']['errors'])) {
            return redirect($processingResult['redirect'])->withErrors($processingResult['with']['errors']);
        }

        if ($processingResult['send_confirmation'] ?? false) {
            $confirmedBooking = Booking::with([
                'user',
                'showtime.movie',
                'showtime.room.cinema',
                'bookingSeats.seat',
                'concessionOrders' => fn ($query) => $query
                    ->where('status', 'paid')
                    ->with('items'),
            ])->findOrFail($booking->id);

            Mail::to($confirmedBooking->user->email)
                ->queue(new BookingConfirmedMail($confirmedBooking));
        }

        return redirect($processingResult['redirect'])->with($processingResult['with']);
    }

    public function resendConfirmationEmail(Booking $booking)
    {
        abort_unless($booking->user_id === auth()->id(), 403);

        if ($booking->status !== 'confirmed' || $booking->payment_status !== 'paid') {
            return redirect()->route('bookings.show', $booking)
                ->withErrors(['email' => 'Chỉ có thể gửi lại email cho đơn đã thanh toán thành công.']);
        }

        $booking->load([
            'user',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'concessionOrders' => fn ($query) => $query
                ->where('status', 'paid')
                ->with('items'),
        ]);

        Mail::to($booking->user->email)
            ->queue(new BookingConfirmedMail($booking));

        return redirect()->route('bookings.show', $booking)
            ->with('success', 'Đã gửi lại email xác nhận đến địa chỉ email đăng ký.');
    }

    private function mockPaymentEnabled(): bool
    {
        return app()->environment(['local', 'testing']);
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
            'showtime.room.cinema',
            'bookingSeats.seat',
            'concessionOrders.items',
        ]);
        $holdRemainingSeconds = $booking->status === 'pending'
            ? $this->remainingHoldSeconds($booking)
            : 0;

        return view('bookings.show', compact('booking', 'holdRemainingSeconds'));
    }

    private function expirePendingHolds(): void
    {
        DB::transaction(function () {
            $expiredBookingIds = Booking::query()
                ->where('status', 'pending')
                ->where(function ($query) {
                    $query->whereNull('hold_expires_at')
                        ->orWhere('hold_expires_at', '<=', now());
                })
                ->whereDoesntHave('payments', fn ($query) => $query
                    ->where('status', Payment::STATUS_PENDING)
                    ->where('created_at', '>=', now()->subMinutes(30)))
                ->lockForUpdate()
                ->pluck('id');

            if ($expiredBookingIds->isEmpty()) {
                return;
            }

            Booking::query()
                ->whereIn('id', $expiredBookingIds)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'payment_status' => 'timeout',
                    'ticket_status' => 'cancelled',
                ]);
            BookingSeat::query()
                ->whereIn('booking_id', $expiredBookingIds)
                ->update(['ticket_status' => 'cancelled']);
            ConcessionOrder::query()
                ->whereIn('booking_id', $expiredBookingIds)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'fulfillment_status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'Booking đã hết thời gian giữ ghế.',
                ]);
        });
    }

    private function occupiedSeatIds(int $showtimeId, ?int $exceptBookingId = null): array
    {
        return BookingSeat::where('showtime_id', $showtimeId)
            ->whereHas('booking', function ($query) use ($exceptBookingId) {
                $query->where(function ($query) {
                    $query->where('status', 'confirmed')
                        ->orWhere(function ($query) {
                            $query->where('status', 'pending')
                                ->whereNotNull('hold_expires_at')
                                ->where('hold_expires_at', '>', now());
                        });
                });

                if ($exceptBookingId) {
                    $query->where('bookings.id', '!=', $exceptBookingId);
                }
            })
            ->pluck('seat_id')
            ->map(fn ($seatId) => (int) $seatId)
            ->all();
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
