<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Seat;
use App\Models\Showtime;
use App\Services\ConcessionOrderPricing;
use App\Services\ShowtimeRules;
use App\Services\SingleSeatRule;
use App\Services\TicketPriceCalculator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index(Request $request, TicketPriceCalculator $priceCalculator)
    {
        $filters = $request->validate([
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'showtime_id' => ['nullable', 'integer', 'exists:showtimes,id'],
        ]);
        $user = $request->user();
        $cinemas = $user->assignedCinemas()->orderBy('name')->get();
        $cinemaIds = $user->assignedCinemaIds()->map(fn ($id) => (int) $id);
        $cinemaId = isset($filters['cinema_id']) ? (int) $filters['cinema_id'] : null;

        if ($cinemaId && ! $user->canAccessCinema($cinemaId)) {
            abort(403, 'Bạn không được phân công tại rạp này.');
        }

        $date = $filters['date'] ?? now()->toDateString();
        $showtimes = Showtime::query()
            ->where('status', 'scheduled')
            ->whereDate('starts_at', $date)
            ->where('starts_at', '>', now())
            ->whereHas('room', fn ($query) => $query
                ->where('is_active', true)
                ->whereIn('cinema_id', $cinemaIds)
                ->whereHas('cinema', fn ($cinema) => $cinema->where('is_active', true)))
            ->when($cinemaId, fn ($query) => $query->whereHas(
                'room',
                fn ($room) => $room->where('cinema_id', $cinemaId)
            ))
            ->with(['movie', 'room.cinema', 'format'])
            ->orderBy('starts_at')
            ->get();
        $selectedShowtime = null;
        $seatData = null;

        if (isset($filters['showtime_id'])) {
            $selectedShowtime = $showtimes->firstWhere('id', (int) $filters['showtime_id']);
            if (! $selectedShowtime) {
                throw ValidationException::withMessages([
                    'showtime_id' => 'Suất chiếu không còn mở bán tại rạp đã chọn.',
                ]);
            }
            $seatData = $this->seatData($selectedShowtime, $priceCalculator);
        }

        $products = ConcessionProduct::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('staff.pos.index', compact(
            'cinemas',
            'cinemaId',
            'date',
            'showtimes',
            'selectedShowtime',
            'seatData',
            'products'
        ) + ['idempotencyKey' => (string) Str::uuid()]);
    }

    public function seats(Showtime $showtime, Request $request, TicketPriceCalculator $priceCalculator)
    {
        $this->assertShowtimeAccess($showtime, $request->user());
        $showtime->load(['movie.format', 'room.cinema', 'room.format', 'format']);
        if ($message = $this->showtimeUnavailableMessage($showtime)) {
            return response()->json(['message' => $message], 409);
        }

        return response()->json($this->seatData($showtime, $priceCalculator));
    }

    public function store(
        Request $request,
        TicketPriceCalculator $priceCalculator,
        SingleSeatRule $singleSeatRule,
        ConcessionOrderPricing $concessionPricing
    ) {
        $validated = $request->validate([
            'cinema_id' => ['required', 'integer', 'exists:cinemas,id'],
            'showtime_id' => ['required', 'integer', 'exists:showtimes,id'],
            'seat_ids' => ['required', 'array', 'min:1', 'max:10'],
            'seat_ids.*' => ['required', 'integer', 'distinct', 'exists:seats,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^[0-9+()\-\s]{8,30}$/'],
            'items' => ['sometimes', 'array', 'max:30'],
            'items.*' => ['required', 'integer', 'min:0', 'max:20'],
            'pos_request_key' => ['required', 'uuid'],
        ], [
            'seat_ids.required' => 'Vui lòng chọn ít nhất một ghế.',
            'seat_ids.max' => 'Mỗi đơn chỉ được bán tối đa 10 ghế.',
            'seat_ids.*.distinct' => 'Không thể chọn trùng ghế.',
            'customer_phone.regex' => 'Số điện thoại khách hàng không hợp lệ.',
        ]);

        $user = $request->user();
        abort_unless($user->canAccessCinema((int) $validated['cinema_id']), 403);
        $quantities = collect($validated['items'] ?? [])
            ->mapWithKeys(fn ($quantity, $productId) => [(int) $productId => (int) $quantity])
            ->filter(fn (int $quantity) => $quantity > 0)
            ->sortKeys();

        try {
            $booking = DB::transaction(function () use (
                $validated,
                $quantities,
                $user,
                $priceCalculator,
                $singleSeatRule,
                $concessionPricing
            ) {
                $existing = Booking::query()
                    ->where('pos_request_key', $validated['pos_request_key'])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if ($existing->sold_by !== $user->id) {
                        throw ValidationException::withMessages([
                            'booking' => 'Mã yêu cầu này đã được một nhân viên khác sử dụng.',
                        ]);
                    }

                    return $existing;
                }

                $showtime = Showtime::query()
                    ->whereKey($validated['showtime_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $showtime->load(['movie.format', 'room.cinema', 'room.format', 'format']);

                if (
                    (int) $showtime->room->cinema_id !== (int) $validated['cinema_id']
                    || ! $user->canAccessCinema((int) $showtime->room->cinema_id)
                ) {
                    abort(403, 'Suất chiếu không thuộc rạp được phân công.');
                }

                if ($message = $this->showtimeUnavailableMessage($showtime)) {
                    throw ValidationException::withMessages(['showtime_id' => $message]);
                }

                $seats = Seat::query()
                    ->whereIn('id', $validated['seat_ids'])
                    ->where('room_id', $showtime->room_id)
                    ->lockForUpdate()
                    ->get();
                if (
                    $seats->count() !== count($validated['seat_ids'])
                    || $seats->contains(fn (Seat $seat) => ! $seat->is_active)
                ) {
                    throw ValidationException::withMessages([
                        'seat_ids' => 'Một hoặc nhiều ghế không khả dụng hoặc không thuộc phòng chiếu.',
                    ]);
                }

                $occupiedSeatIds = $this->occupiedSeatIds((int) $showtime->id);
                if (array_intersect(array_map('intval', $validated['seat_ids']), $occupiedSeatIds) !== []) {
                    throw ValidationException::withMessages([
                        'seat_ids' => 'Ghế vừa được khách khác đặt hoặc giữ. Vui lòng tải lại sơ đồ ghế.',
                    ]);
                }

                $roomSeats = Seat::query()
                    ->where('room_id', $showtime->room_id)
                    ->orderBy('row_number')
                    ->orderBy('seat_number')
                    ->get();
                if ($singleSeatRule->leavesSingleSeat($roomSeats, $occupiedSeatIds, $validated['seat_ids'])) {
                    throw ValidationException::withMessages([
                        'seat_ids' => 'Lựa chọn này sẽ để lại một ghế trống duy nhất. Vui lòng chọn ghế khác.',
                    ]);
                }

                $prices = $priceCalculator->pricesForSeats($showtime, $seats);
                $bookingCode = Booking::generateBookingCode();
                $booking = Booking::create([
                    'user_id' => null,
                    'sold_by' => $user->id,
                    'showtime_id' => $showtime->id,
                    'booking_code' => $bookingCode,
                    'customer_name' => $validated['customer_name'],
                    'customer_phone' => trim($validated['customer_phone']),
                    'pos_request_key' => $validated['pos_request_key'],
                    'total_amount' => $prices->sum(),
                    'status' => 'confirmed',
                    'payment_method' => 'cash_counter',
                    'payment_status' => 'paid',
                    'payment_reference' => 'YF-POS-'.Str::upper(Str::random(16)),
                    'paid_at' => now(),
                    'qr_code' => Booking::generateQrSvg($bookingCode),
                    'ticket_status' => 'available',
                ]);

                foreach ($seats as $seat) {
                    BookingSeat::create([
                        'booking_id' => $booking->id,
                        'showtime_id' => $showtime->id,
                        'seat_id' => $seat->id,
                        'price' => $prices[$seat->id],
                        'ticket_code' => BookingSeat::generateTicketCode(),
                    ]);
                }

                if ($quantities->isNotEmpty()) {
                    $items = $concessionPricing->pricedItems($quantities);
                    $order = ConcessionOrder::create([
                        'order_code' => ConcessionOrder::generateOrderCode(),
                        'user_id' => null,
                        'booking_id' => $booking->id,
                        'created_by' => $user->id,
                        'cinema_id' => $showtime->room->cinema_id,
                        'total_amount' => $concessionPricing->totalAmount($items),
                        'status' => 'paid',
                        'fulfillment_status' => 'pending',
                        'payment_status' => 'paid',
                        'payment_method' => 'cash_counter',
                        'paid_at' => now(),
                        'paid_by' => $user->id,
                    ]);
                    $concessionPricing->persistItems($order, $items);
                }

                AdminActivityLog::create([
                    'actor_id' => $user->id,
                    'action' => 'staff.pos.sale',
                    'subject_type' => 'Booking',
                    'subject_id' => (string) $booking->id,
                    'http_method' => 'POST',
                    'response_status' => 201,
                ]);

                return $booking;
            });
        } catch (QueryException $exception) {
            if (! in_array($exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            $booking = Booking::query()
                ->where('pos_request_key', $validated['pos_request_key'])
                ->where('sold_by', $user->id)
                ->first();
            if (! $booking) {
                throw $exception;
            }
        }

        return redirect()->route('staff.bookings.show', $booking)
            ->with('success', 'Đã bán vé tại quầy và ghi nhận thanh toán tiền mặt.');
    }

    private function seatData(Showtime $showtime, TicketPriceCalculator $priceCalculator): array
    {
        $seats = Seat::query()
            ->where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get();
        $activeSeats = $seats->where('is_active', true)->values();
        $prices = $priceCalculator->pricesForSeats($showtime, $activeSeats);
        $occupied = BookingSeat::query()
            ->where('showtime_id', $showtime->id)
            ->whereHas('booking', fn ($query) => $query->where(function ($status) {
                $status->where(function ($paid) {
                    $paid->where('status', 'confirmed')->where('payment_status', 'paid');
                })->orWhere(function ($held) {
                    $held->where('status', 'pending')
                        ->whereNotNull('hold_expires_at')
                        ->where('hold_expires_at', '>', now());
                });
            }))
            ->with('booking:id,status')
            ->get(['seat_id', 'booking_id'])
            ->mapWithKeys(fn (BookingSeat $bookingSeat) => [
                $bookingSeat->seat_id => $bookingSeat->booking->status === 'confirmed'
                    ? 'booked'
                    : 'held',
            ]);

        return [
            'seats' => $seats->map(fn (Seat $seat) => [
                'id' => $seat->id,
                'code' => $seat->seat_code ?: chr(64 + (int) $seat->row_number).$seat->seat_number,
                'row' => $seat->row_number,
                'number' => $seat->seat_number,
                'type' => $seat->seat_type,
                'active' => $seat->is_active,
                'status' => ! $seat->is_active ? 'inactive' : ($occupied[$seat->id] ?? 'available'),
                'price' => $prices[$seat->id] ?? null,
            ])->all(),
            'showtime' => [
                'id' => $showtime->id,
                'movie' => $showtime->movie->title,
                'room' => $showtime->room->name,
                'starts_at' => $showtime->starts_at->format('d/m/Y H:i'),
            ],
        ];
    }

    private function occupiedSeatIds(int $showtimeId): array
    {
        return BookingSeat::query()
            ->where('showtime_id', $showtimeId)
            ->whereHas('booking', fn ($query) => $query->where(function ($status) {
                $status->where(function ($paid) {
                    $paid->where('status', 'confirmed')->where('payment_status', 'paid');
                })->orWhere(function ($held) {
                    $held->where('status', 'pending')
                        ->whereNotNull('hold_expires_at')
                        ->where('hold_expires_at', '>', now());
                });
            }))
            ->pluck('seat_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function assertShowtimeAccess(Showtime $showtime, $user): void
    {
        $showtime->load('room.cinema');
        abort_unless(
            $showtime->room?->cinema_id && $user->canAccessCinema((int) $showtime->room->cinema_id),
            403,
            'Bạn không được phân công tại rạp này.'
        );
    }

    private function showtimeUnavailableMessage(Showtime $showtime): ?string
    {
        if ($showtime->status !== 'scheduled' || $showtime->starts_at->lte(now()) || $showtime->ends_at->lte(now())) {
            return 'Suất chiếu đã bắt đầu hoặc ngừng bán.';
        }

        if (
            ! $showtime->room?->is_active
            || ! $showtime->room->cinema?->is_active
            || ! $showtime->format?->is_active
            || $showtime->movie->status === 'inactive'
            || $showtime->movie->age_rating === 'C'
            || ! ShowtimeRules::supportsFormat(
                [(int) $showtime->movie->format_id],
                [(int) $showtime->room->format_id],
                (int) $showtime->format_id
            )
        ) {
            return 'Suất chiếu không còn hợp lệ hoặc đã ngừng bán.';
        }

        return null;
    }
}
