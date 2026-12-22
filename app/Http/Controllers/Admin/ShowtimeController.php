<?php

namespace App\Http\Controllers\Admin;

use App\Models\Booking;
use App\Services\Booking\BookingReleaser;
use App\Http\Controllers\Controller;
use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Services\ShowtimeAvailabilityService;
use App\Services\TicketPriceCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ShowtimeController extends Controller
{
    private function authorizeCinemaScope(Request $request): void
    {
        abort_unless($request->user()->hasPermission('manage_cinema'), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeCinemaScope($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
            'date' => ['nullable', 'date'],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'status' => ['nullable', 'in:scheduled,cancelled'],
            'period' => ['nullable', 'in:recent,all'],
        ]);
        $filters['period'] ??= 'recent';
        $now = now();
        // Mặc định chỉ hiện suất từ 3 ngày trước trở đi; suất cũ hơn vẫn giữ (vé, báo cáo cần), xem bằng ô ngày hoặc "Tất cả".
        $recentFrom = now(config('app.timezone'))->subDays(3)->startOfDay();

        $showtimes = Showtime::with([
            'movie.format',
            'movie.formats',
            'room.cinema',
            'room.format',
            'room.formats',
            'format',
        ])
            ->when(! $request->user()->managesAllCinemas(), fn ($query) => $query->whereHas(
                'room',
                fn ($room) => $room->whereIn('cinema_id', $request->user()->assignedCinemaIds())
            ))
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);

                $query->where(function ($query) use ($search) {
                    $query->whereHas('movie', fn ($movie) => $movie->where('title', 'like', "%{$search}%"))
                        ->orWhereHas('room', fn ($room) => $room->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(! empty($filters['movie_id']), fn ($query) => $query->where('movie_id', $filters['movie_id']))
            ->when(! empty($filters['date']), fn ($query) => $query->whereDate('starts_at', $filters['date']))
            ->when(! empty($filters['cinema_id']), fn ($query) => $query->whereHas(
                'room',
                fn ($room) => $room->where('cinema_id', $filters['cinema_id'])
            ))
            ->when(! empty($filters['room_id']), fn ($query) => $query->where('room_id', $filters['room_id']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(
                empty($filters['date']) && $filters['period'] === 'recent',
                fn ($query) => $query->where('starts_at', '>=', $recentFrom)
            )
            // Suất chưa chiếu xong lên đầu (gần nhất trước), sau đó tới suất đã chiếu (mới nhất trước).
            ->orderByRaw('CASE WHEN ends_at >= ? THEN 0 ELSE 1 END', [$now])
            ->orderByRaw('CASE WHEN ends_at >= ? THEN starts_at END ASC', [$now])
            ->orderByDesc('starts_at')
            ->paginate(10)
            ->withQueryString();

        $movies = Movie::with('formats')
            ->orderBy('title')
            ->get(['id', 'title', 'format_id']);

        $cinemas = Cinema::query()
            ->when(
                ! $request->user()->managesAllCinemas(),
                fn ($query) => $query->whereKey($request->user()->assignedCinemaIds())
            )
            ->orderBy('name')
            ->get(['id', 'name']);

        $rooms = Room::with(['cinema', 'formats'])
            ->when(
                ! $request->user()->managesAllCinemas(),
                fn ($query) => $query->whereIn('cinema_id', $request->user()->assignedCinemaIds())
            )
            ->orderBy('name')
            ->get();

        return view('admin.showtimes.index', compact(
            'showtimes',
            'movies',
            'cinemas',
            'rooms',
            'filters'
        ));
    }

    public function create()
    {
        $movies = Movie::with(['format', 'formats'])
            ->where('status', '!=', 'inactive')
            ->orderBy('title')
            ->get();

        $rooms = Room::with(['cinema', 'format', 'formats'])
            ->where('is_active', true)
            ->whereHas('cinema', fn ($query) => $query->where('is_active', true))
            ->when(! request()->user()->managesAllCinemas(), fn ($query) => $query->whereIn('cinema_id', request()->user()->assignedCinemaIds()))
            ->orderBy('name')
            ->get();

        $formats = Format::whereIn('slug', ['2d', '3d', 'imax'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('admin.showtimes.create', compact(
            'movies',
            'rooms',
            'formats'
        ));
    }

    public function availableSlots(
        Request $request,
        ShowtimeAvailabilityService $availability
    ): JsonResponse {
        $data = $request->validate([
            'movie_id' => ['required', 'integer', 'exists:movies,id'],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'format_id' => ['required', 'integer', 'exists:formats,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'ignore_showtime_id' => ['nullable', 'integer', 'exists:showtimes,id'],
            'is_special' => ['nullable', 'boolean'],
        ]);

        $movie = Movie::with('formats')->findOrFail($data['movie_id']);
        $room = Room::with(['cinema', 'formats'])->findOrFail($data['room_id']);
        $format = Format::findOrFail($data['format_id']);

        abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);
        $this->assertFormatSupported($movie, $room, $format);
        \App\Services\ShowtimeRules::assertMovieSchedulable($movie, Carbon::parse($data['date'], config('app.timezone'))->endOfDay(), 'movie_id');

        $slots = $availability->availableSlots(
            $movie,
            $room,
            $data['date'],
            isset($data['ignore_showtime_id'])
                ? (int) $data['ignore_showtime_id']
                : null
        );

        // Loại ngày (ngày thường / cuối tuần theo dịch vụ thời gian bên thứ ba / ngày lễ) và giá vé dự kiến
        // của từng khung giờ theo bảng giá + quy tắc giá hiện hành, để admin thấy phụ thu được áp tự động.
        $calculator = app(TicketPriceCalculator::class);
        $basePrices = $calculator->basePrices();
        $day = Carbon::parse($data['date'], config('app.timezone'))->startOfDay();
        $calendar = app(\App\Services\CalendarDayService::class)->describe($day);
        $isHoliday = app(\App\Services\PricingHolidayCalendar::class)->isHoliday($day);
        $seats = collect(['standard', 'vip', 'couple'])->values()
            ->map(fn ($type, $index) => (new \App\Models\Seat)->forceFill(['id' => $index + 1, 'seat_type' => $type]));
        $slots = collect($slots)->map(function (array $slot) use ($calculator, $basePrices, $data, $format, $seats) {
            $draft = (new Showtime)->forceFill([
                ...$basePrices,
                'format_id' => $format->id,
                'is_special' => (bool) ($data['is_special'] ?? false),
            ]);
            $draft->starts_at = Carbon::parse($data['date'].' '.$slot['time'], config('app.timezone'));
            $prices = $calculator->pricesForSeats($draft, $seats)->values();

            return $slot + ['prices' => ['standard' => $prices[0], 'vip' => $prices[1], 'couple' => $prices[2]]];
        })->values();
        $weekdayNames = ['monday' => 'Thứ Hai', 'tuesday' => 'Thứ Ba', 'wednesday' => 'Thứ Tư', 'thursday' => 'Thứ Năm', 'friday' => 'Thứ Sáu', 'saturday' => 'Thứ Bảy', 'sunday' => 'Chủ Nhật'];

        return response()->json([
            'slots' => $slots,
            'day' => [
                'label' => ($weekdayNames[$calendar['day']] ?? $calendar['day']).' '.$day->format('d/m/Y'),
                'type' => $isHoliday ? 'holiday' : ($calendar['weekend'] ? 'weekend' : 'weekday'),
                'type_label' => $isHoliday ? 'Ngày lễ' : ($calendar['weekend'] ? 'Cuối tuần' : 'Ngày thường'),
                // Cuối tuần / ngày lễ nhưng khung phụ thu tương ứng đang tắt: nhắc admin vì giá sẽ như ngày thường.
                'surcharge_off' => ($isHoliday || $calendar['weekend']) && ! \App\Models\PricingRule::query()
                    ->where('preset', $isHoliday ? \App\Models\PricingRule::PRESET_HOLIDAY : \App\Models\PricingRule::PRESET_WEEKEND)
                    ->where('is_active', true)
                    ->exists(),
                // Có tích "Suất chiếu đặc biệt" nhưng phụ thu suất đặc biệt đang tắt: tích vào không đổi giá.
                'special_off' => (bool) ($data['is_special'] ?? false) && \App\Models\PricingRule::activeSpecialSurcharge() === null,
            ],
            'base_prices' => $basePrices,
        ]);
    }

    public function store(
        Request $request,
        ShowtimeAvailabilityService $availability
    )
    {
        // Suất mới luôn mở bán; tạo sẵn suất ở trạng thái "Đã hủy" không có ý nghĩa.
        $request->merge(['status' => 'scheduled']);
        $data = $this->validateShowtime($request);
        $room = Room::findOrFail($data['room_id']);
        abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);
        $basePrices = app(TicketPriceCalculator::class)->basePrices();

        DB::transaction(function () use ($data, $basePrices, $availability) {
            $room = Room::whereKey($data['room_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $movie = Movie::whereKey($data['movie_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureFormatCompatibility($data, $movie, $room);
            $this->assertRequestedTimeIsAvailable(
                $data,
                $movie,
                $room,
                $availability
            );

            $this->ensureRoomIsAvailable(
                $data['room_id'],
                $data['starts_at'],
                $data['ends_at']
            );

            Showtime::create([
                ...$data,
                ...$basePrices,
            ]);
        });

        return redirect()
            ->route('admin.showtimes.index')
            ->with('success', 'Thêm suất chiếu thành công!');
    }

    public function edit(Showtime $showtime)
    {
        abort_unless(request()->user()->canManageCinema((int) $showtime->room->cinema_id), 403);
        $movies = Movie::with(['format', 'formats'])
            ->where('status', '!=', 'inactive')
            ->orderBy('title')
            ->get();

        $rooms = Room::with(['cinema', 'format', 'formats'])
            ->when(
                ! request()->user()->managesAllCinemas(),
                fn ($query) => $query->whereIn('cinema_id', request()->user()->assignedCinemaIds())
            )
            ->orderBy('name')
            ->get();

        $formats = Format::whereIn('slug', ['2d', '3d', 'imax'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $showtime->load([
            'movie.formats',
            'room.formats',
            'format',
        ]);

        return view(
            'admin.showtimes.edit',
            compact('showtime', 'movies', 'rooms', 'formats')
        );
    }

    public function update(
        Request $request,
        Showtime $showtime,
        ShowtimeAvailabilityService $availability
    )
    {
        abort_unless($request->user()->canManageCinema((int) $showtime->room->cinema_id), 403);
        $data = $this->validateShowtime($request);
        $targetRoom = Room::findOrFail($data['room_id']);
        abort_unless($request->user()->canManageCinema((int) $targetRoom->cinema_id), 403);

        DB::transaction(function () use ($data, $showtime, $availability) {
            $room = Room::whereKey($data['room_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $movie = Movie::whereKey($data['movie_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $lockedShowtime = Showtime::whereKey($showtime->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShowtime->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'showtime' => 'Suất chiếu đã có đơn đặt vé. Không thể thay đổi phim, phòng hoặc thời gian để bảo toàn lịch sử.',
                ]);
            }

            $this->ensureFormatCompatibility($data, $movie, $room);
            $this->assertRequestedTimeIsAvailable(
                $data,
                $movie,
                $room,
                $availability,
                $lockedShowtime->id
            );

            $this->ensureRoomIsAvailable(
                $data['room_id'],
                $data['starts_at'],
                $data['ends_at'],
                $lockedShowtime->id
            );

            $lockedShowtime->update($data);
        });

        return redirect()
            ->route('admin.showtimes.index')
            ->with('success', 'Cập nhật suất chiếu thành công!');
    }

    public function destroy(Showtime $showtime)
    {
        abort_unless(request()->user()->canManageCinema((int) $showtime->room->cinema_id), 403);

        // Suất đã bán vé: chuyển sang trang hủy suất (hoàn tiền + email khách) cho đúng suất này.
        if (
            $showtime->status === 'scheduled'
            && ($showtime->starts_at->isFuture() || $showtime->canBeCancelledForIncident())
            && $showtime->bookings()->where('status', 'confirmed')->exists()
        ) {
            return redirect()
                ->route('admin.rooms.cancel-showtimes', ['room' => $showtime->room_id, 'showtime' => $showtime->id])
                ->with('warning', $showtime->starts_at->isFuture()
                    ? 'Suất này đã có khách mua vé. Xem số tiền phải hoàn bên dưới, ghi lý do rồi xác nhận để hủy suất và báo cho khách.'
                    : 'Suất này đã bắt đầu chiếu. Chỉ hủy khi suất gặp sự cố (hỏng máy chiếu, mất điện...): mọi khách, kể cả người đã vào phòng, được hoàn tiền.');
        }

        $action = DB::transaction(function () use ($showtime) {
            $lockedShowtime = Showtime::whereKey($showtime->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShowtime->ends_at->isPast()) {
                throw ValidationException::withMessages([
                    'showtime' => 'Suất chiếu này đã chiếu xong, không hủy được nữa.',
                ]);
            }

            if ($lockedShowtime->bookings()->where('status', 'confirmed')->exists()) {
                throw ValidationException::withMessages([
                    'showtime' => 'Suất chiếu đã có khách mua vé và đã bắt đầu, không hủy được nữa.',
                ]);
            }

            if (! $lockedShowtime->bookings()->exists()) {
                $lockedShowtime->delete();

                return 'deleted';
            }

            // Đi qua BookingReleaser để trả ghế, trả lượt voucher và hủy đồ ăn chưa thanh toán.
            $releaser = app(BookingReleaser::class);
            $lockedShowtime->bookings()
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get()
                ->each(fn (Booking $booking) => $releaser->releaseLocked($booking, [
                    'payment_status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancelled_by' => request()->user()->id,
                    'cancel_reason' => 'Suất chiếu bị hủy.',
                ], 'Suất chiếu bị hủy.', request()->user()->id));

            $lockedShowtime->update([
                'status' => 'cancelled',
            ]);

            return 'cancelled';
        });

        return redirect()
            ->route('admin.showtimes.index')
            ->with(
                'success',
                $action === 'deleted'
                    ? 'Đã xóa suất chiếu chưa phát sinh đơn vé.'
                    : 'Đã hủy suất chiếu và các đơn đang chờ thanh toán.'
            );
    }

    private function validateShowtime(Request $request): array
    {
        if ($request->filled('starts_on') && $request->filled('starts_time')) {
            $request->merge([
                'starts_at' => $request->input('starts_on') . ' ' . $request->input('starts_time'),
            ]);
        }

        $data = $request->validate([
            'movie_id' => 'required|integer|exists:movies,id',
            'room_id' => 'required|integer|exists:rooms,id',
            'starts_on' => 'required|date_format:Y-m-d',
            'starts_time' => 'required|date_format:H:i',
            'starts_at' => 'required|date|after:now|before:'.now()->addYear()->toDateString(),
            'status' => 'required|in:scheduled,cancelled',
            'format_id' => 'required|integer|exists:formats,id,is_active,1',
            'is_special' => 'sometimes|boolean',
        ], [
            'starts_at.after' => 'Thời gian bắt đầu phải sau thời điểm hiện tại. Vui lòng chọn giờ chiếu sắp tới.',
            'starts_at.before' => 'Chỉ xếp suất chiếu trong vòng một năm tới.',
        ], [
            'starts_at' => 'thời gian bắt đầu',
        ]);

        unset($data['starts_on'], $data['starts_time']);
        $data['is_special'] = $request->boolean('is_special');

        $movie = Movie::with(['format', 'formats'])
            ->findOrFail($data['movie_id']);

        $room = Room::with(['cinema', 'format', 'formats'])
            ->findOrFail($data['room_id']);

        $format = Format::findOrFail($data['format_id']);

        if (! $room->is_active || ! $room->cinema?->is_active) {
            throw ValidationException::withMessages([
                'room_id' => 'Phòng chiếu hoặc rạp hiện không hoạt động.',
            ]);
        }

        $this->assertFormatSupported($movie, $room, $format);
        if ($data['status'] === 'scheduled') {
            \App\Services\ShowtimeRules::assertMovieSchedulable($movie, Carbon::parse($data['starts_at']));
        }

        $data['ends_at'] = Carbon::parse($data['starts_at'])
            ->addMinutes((int) $movie->duration)
            ->toDateTimeString();

        return $data;
    }

    private function ensureRoomIsAvailable(
        int|string $roomId,
        string $startsAt,
        string $endsAt,
        ?int $ignoreId = null
    ): void {
        $conflict = Showtime::where('room_id', $roomId)
            ->where('status', 'scheduled')
            ->where('starts_at', '<', Carbon::parse($endsAt)->addMinutes(15))
            ->where('ends_at', '>', Carbon::parse($startsAt)->subMinutes(15))
            ->when(
                $ignoreId,
                fn ($query) => $query->where('id', '!=', $ignoreId)
            )
            ->lockForUpdate()
            ->first(['id']) !== null;

        if ($conflict) {
            throw ValidationException::withMessages([
                'starts_at' => 'Phòng này đã có suất chiếu trùng thời gian. Vui lòng chọn giờ khác.',
            ]);
        }
    }

    private function assertRequestedTimeIsAvailable(
        array $data,
        Movie $movie,
        Room $room,
        ShowtimeAvailabilityService $availability,
        ?int $ignoreShowtimeId = null
    ): void {
        $startsAt = Carbon::parse($data['starts_at']);
        $availableTimes = $availability->availableSlots(
            $movie,
            $room,
            $startsAt->toDateString(),
            $ignoreShowtimeId
        )->pluck('time')->all();

        if (! in_array($startsAt->format('H:i'), $availableTimes, true)) {
            throw ValidationException::withMessages([
                'starts_time' => 'Giờ bắt đầu không nằm trong khung giờ trống của phòng. Vui lòng chọn lại.',
            ]);
        }
    }

    private function ensureFormatCompatibility(
        array $data,
        Movie $movie,
        Room $room
    ): void {
        $movie->load(['format', 'formats']);
        $room->load(['cinema', 'format', 'formats']);

        $format = Format::whereKey($data['format_id'])
            ->firstOrFail();

        $this->assertFormatSupported($movie, $room, $format);
    }

    private function assertFormatSupported(
        Movie $movie,
        Room $room,
        Format $format
    ): void {
        $movieSupportsFormat = $movie->formats()
            ->whereKey($format->id)
            ->exists();

        $roomSupportsFormat = $room->formats()
            ->whereKey($format->id)
            ->exists();

        if (
            $movie->status === 'inactive'
            || ! $format->is_active
            || ! in_array($format->slug, ['2d', '3d', 'imax'], true)
            || ! $room->is_active
            || ! $room->cinema?->is_active
            || ! $movieSupportsFormat
            || ! $roomSupportsFormat
        ) {
            throw ValidationException::withMessages([
                'room_id' => 'Phim và phòng chiếu không cùng hỗ trợ định dạng suất chiếu đã chọn.',
            ]);
        }
    }
}
