<?php

namespace App\Http\Controllers\Staff;

use App\Models\Promotion;
use App\Services\Promotion\PromotionService;
use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Seat;
use App\Models\Showtime;
use App\Services\Booking\SeatOccupancy;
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
        // Nhân viên chỉ thuộc một rạp: chọn sẵn rạp đó.
        if (! $cinemaId && $cinemas->count() === 1) {
            $cinemaId = (int) $cinemas->first()->id;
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
        $showtime->load(['movie.format', 'movie.formats', 'room.cinema', 'room.format', 'room.formats', 'format']);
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
            'customer_phone' => ['required', 'string', 'max:30', new \App\Rules\VietnamesePhone],
            'items' => ['sometimes', 'array', 'max:30'],
            'items.*' => ['required', 'integer', 'min:0', 'max:20'],
            'pos_request_key' => ['required', 'uuid'],
            'promotion_code' => ['nullable', 'string', 'max:50'],
            'ticket_counts' => ['sometimes', 'array'],
            'ticket_counts.student' => ['nullable', 'integer', 'min:0', 'max:10'],
            'ticket_counts.child' => ['nullable', 'integer', 'min:0', 'max:10'],
            'proof_checked' => ['nullable', 'boolean'],
        ], [
            'seat_ids.required' => 'Vui lòng chọn ít nhất một ghế.',
            'seat_ids.max' => 'Mỗi đơn chỉ được bán tối đa 10 ghế.',
            'seat_ids.*.distinct' => 'Không thể chọn trùng ghế.',
            'customer_phone.regex' => 'Số điện thoại khách hàng không hợp lệ.',
        ]);

        $user = $request->user();
        abort_unless($user->canAccessCinema((int) $validated['cinema_id']), 403);
        // Tiền mặt bán tại quầy phải vào phiếu giao ca: bắt mở ca tại đúng rạp trước khi bán.
        \App\Services\Staff\ShiftGuard::assertOpen($user, (int) $validated['cinema_id'], 'pos');
        $quantities = collect($validated['items'] ?? [])
            ->mapWithKeys(fn ($quantity, $productId) => [(int) $productId => (int) $quantity])
            ->filter(fn (int $quantity) => $quantity > 0)
            ->sortKeys();

        // Bấm bán hai lần (mạng chậm): mở lại đơn đã tạo. Không khóa dòng ở đây vì khóa một dòng chưa có
        // làm hai quầy bán cùng lúc chờ lẫn nhau; bấm trùng đúng cùng lúc đã có khóa duy nhất trong kho dữ liệu chặn.
        $existing = Booking::query()->where('pos_request_key', $validated['pos_request_key'])->first();
        if ($existing) {
            if ((int) $existing->sold_by !== (int) $user->id) {
                throw ValidationException::withMessages([
                    'booking' => 'Mã yêu cầu này đã được một nhân viên khác sử dụng.',
                ]);
            }

            return $this->soldResponse($existing);
        }

        try {
            $booking = DB::transaction(function () use (
                $validated,
                $quantities,
                $user,
                $priceCalculator,
                $singleSeatRule,
                $concessionPricing
            ) {
                $showtime = Showtime::query()
                    ->whereKey($validated['showtime_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                // Lần bấm trùng vừa chờ lần đầu bán xong: trả lại đúng đơn đó.
                $sold = Booking::query()
                    ->where('pos_request_key', $validated['pos_request_key'])
                    ->where('sold_by', $user->id)
                    ->first();
                if ($sold) {
                    return $sold;
                }
                $showtime->load(['movie.format', 'movie.formats', 'room.cinema', 'room.format', 'room.formats', 'format']);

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
                $orphans = $singleSeatRule->orphanedSeatIds($roomSeats, $occupiedSeatIds, $validated['seat_ids']);
                if ($orphans !== []) {
                    $labels = $roomSeats->whereIn('id', $orphans)
                        ->map(fn (Seat $seat) => $seat->seat_code ?: chr(64 + (int) $seat->row_number).$seat->seat_number)
                        ->implode(', ');
                    throw ValidationException::withMessages([
                        'seat_ids' => 'Lựa chọn này bỏ trống ghế lẻ '.$labels.'. Hãy bán kèm ghế đó hoặc chọn các ghế sát nhau.',
                    ]);
                }

                $prices = $priceCalculator->pricesForSeats($showtime, $seats);
                // Vé HSSV/U22, trẻ em: nhân viên nhập số lượng, hệ thống gán vào ghế phù hợp và tính giá.
                $ticketTypePricing = app(\App\Services\TicketTypePricing::class);
                $ticketCounts = array_filter(array_map('intval', $validated['ticket_counts'] ?? []));
                if (array_sum($ticketCounts) > $seats->count()) {
                    throw ValidationException::withMessages(['ticket_types' => 'Số vé ưu đãi nhiều hơn số ghế đã chọn.']);
                }
                if (($ticketCounts['child'] ?? 0) >= $seats->count()) {
                    throw ValidationException::withMessages(['ticket_types' => 'Trẻ em dưới 13 tuổi phải đi cùng người lớn: cần ít nhất một vé không phải vé trẻ em.']);
                }
                if ($ticketCounts !== [] && empty($validated['proof_checked'])) {
                    throw ValidationException::withMessages(['proof_checked' => 'Có vé ưu đãi: hãy xem thẻ học sinh, sinh viên, căn cước hoặc tuổi của trẻ rồi đánh dấu "Đã xem giấy tờ".']);
                }
                $seatTicketTypes = $ticketCounts === [] ? [] : $ticketTypePricing->assignByCount($showtime, $seats, $ticketCounts);
                foreach ($seatTicketTypes as $seatId => $type) {
                    $prices[$seatId] = $ticketTypePricing->priceFor($showtime, $seats->firstWhere('id', $seatId)->seat_type, (float) $prices[$seatId], $type);
                }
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
                    // Bán tại quầy: vé giấy được in ngay.
                    'tickets_printed_at' => now(),
                    'tickets_printed_by' => $user->id,
                ]);

                foreach ($seats as $seat) {
                    $isDiscount = isset($seatTicketTypes[$seat->id]);
                    BookingSeat::create([
                        'booking_id' => $booking->id,
                        'showtime_id' => $showtime->id,
                        'seat_id' => $seat->id,
                        'price' => $prices[$seat->id],
                        'ticket_type' => $seatTicketTypes[$seat->id] ?? \App\Services\TicketTypePricing::ADULT,
                        'ticket_code' => BookingSeat::generateTicketCode(),
                        // Nhân viên đã xem giấy tờ tận mắt khi bán.
                        'proof_status' => $isDiscount ? 'accepted' : null,
                        'proof_checked_by' => $isDiscount ? $user->id : null,
                        'proof_checked_at' => $isDiscount ? now() : null,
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
                        'payment_method' => 'cash_counter',
                        'paid_at' => now(),
                        'paid_by' => $user->id,
                    ]);
                    $concessionPricing->persistItems($order, $items);
                }

                if (filled($validated['promotion_code'] ?? null)) {
                    // Voucher tại quầy: user_id của usage là null (khách vãng lai), áp kênh POS.
                    app(PromotionService::class)->applyToNewOrder($booking, $validated['promotion_code'], null, Promotion::CHANNEL_POS);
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
            }, 3);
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

        return $this->soldResponse($booking);
    }

    private function soldResponse(Booking $booking)
    {
        return redirect()->route('staff.bookings.show', $booking)
            ->with('print_tickets', true)
            ->with('success', 'Đã bán vé tại quầy và ghi nhận thanh toán tiền mặt. Đang mở trang in vé giấy.');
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
        $occupied = app(SeatOccupancy::class)->statuses((int) $showtime->id);
        $ticketTypes = app(\App\Services\TicketTypePricing::class);
        $offers = $ticketTypes->offersFor($showtime);
        $choices = $offers === [] ? [] : $ticketTypes->choicesForSeats($showtime, $activeSeats);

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
                'choices' => $choices[$seat->id] ?? null,
            ])->all(),
            'ticketOffers' => collect($offers)->keys()
                ->mapWithKeys(fn (string $type) => [$type => \App\Services\TicketTypePricing::label($type)])
                ->all(),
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
        return app(SeatOccupancy::class)->occupiedSeatIds($showtimeId);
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
        return ShowtimeRules::unavailableMessage($showtime);
    }
}
