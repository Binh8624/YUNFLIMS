<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use App\Services\HolidayService;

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
        ]);

        $showtimes = Showtime::with(['movie.format', 'room.cinema', 'room.format', 'format'])
            ->when(! $request->user()->canManageCinema(null), fn ($query) => $query->whereHas(
                'room',
                fn ($room) => $room->where('cinema_id', $request->user()->cinema_id)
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
            ->orderByDesc('starts_at')
            ->paginate(10)
            ->withQueryString();

        $movies = Movie::orderBy('title')->get(['id', 'title']);
        $cinemas = Cinema::orderBy('name')->get(['id', 'name']);
        $rooms = Room::with('cinema')->orderBy('name')->get();

        return view('admin.showtimes.index', compact('showtimes', 'movies', 'cinemas', 'rooms', 'filters'));
    }

    public function create()
    {
        $cinemaId = request()->user()->cinema_id;
        $movies = Movie::with('format')->where('status', '!=', 'inactive')->orderBy('title')->get();

        $rooms = Room::with(['cinema', 'format'])
            ->where('is_active', true)
            ->whereHas('cinema', fn ($query) => $query->where('is_active', true))
            ->when(! request()->user()->canManageCinema(null), fn ($query) => $query->where('cinema_id', $cinemaId))
            ->orderBy('name')
            ->get();
        $formats = Format::whereIn('slug', ['2d', '3d', 'imax'])->where('is_active', true)->orderBy('name')->get();

        return view('admin.showtimes.create', compact('movies', 'rooms', 'formats'));
    }

    public function store(Request $request)
    {
        $data = $this->validateShowtime($request);
        $room = Room::findOrFail($data['room_id']);
        abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);
        DB::transaction(function () use ($data) {
            $room = Room::whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            $movie = Movie::whereKey($data['movie_id'])->lockForUpdate()->firstOrFail();
            $this->ensureFormatCompatibility($data, $movie, $room);
            $this->ensureRoomIsAvailable($data['room_id'], $data['starts_at'], $data['ends_at']);
            Showtime::create($data);
        });

        return redirect()
            ->route('admin.showtimes.index')
            ->with('success', 'Thêm suất chiếu thành công!');
    }

    public function availableSlots(Request $request)
    {
        $data = $request->validate([
            'movie_id' => 'required|integer|exists:movies,id',
            'room_id' => 'required|integer|exists:rooms,id',
            'date' => 'required|date_format:Y-m-d',
        ]);

        $movie = Movie::findOrFail($data['movie_id']);
        $room = Room::with('cinema')->findOrFail($data['room_id']);
        abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);

        $date = Carbon::parse($data['date'])->startOfDay();
        $first = $date->copy()->setTime(8, 0);
        $last = $date->copy()->setTime(23, 0);
        $now = now();

        $slots = [];
        for ($start = $first->copy(); $start->lte($last); $start->addMinutes(30)) {
            if ($start->lt($now)) {
                continue;
            }
            $end = $start->copy()->addMinutes((int) $movie->duration);
            $occupied = Showtime::where('room_id', $room->id)
                ->where('status', 'scheduled')
                ->where('starts_at', '<', $end->copy()->addMinutes(15))
                ->where('ends_at', '>', $start->copy()->subMinutes(15))
                ->exists();
            if (! $occupied) {
                $slots[] = [
                    'time' => $start->format('H:i'),
                    'label' => $start->format('H:i').' – '.$end->format('H:i'),
                ];
            }
        }

        $holiday = app(HolidayService::class)->isWeekendOrHoliday($date);

        return response()->json([
            'slots' => $slots,
            'day_type' => $holiday['day_type'],
            'is_holiday' => $holiday['is_holiday'],
            'is_weekend' => $holiday['is_weekend'],
        ]);
    }

    public function edit(Showtime $showtime)
    {
        abort_unless(request()->user()->canManageCinema((int) $showtime->room->cinema_id), 403);
        $movies = Movie::with('format')->where('status', '!=', 'inactive')->orderBy('title')->get();

        $rooms = Room::with(['cinema', 'format'])->orderBy('name')->get();
        $formats = Format::whereIn('slug', ['2d', '3d', 'imax'])->where('is_active', true)->orderBy('name')->get();

        return view(
            'admin.showtimes.edit',
            compact('showtime', 'movies', 'rooms', 'formats')
        );
    }

    public function update(Request $request, Showtime $showtime)
    {
        abort_unless($request->user()->canManageCinema((int) $showtime->room->cinema_id), 403);
        $data = $this->validateShowtime($request);
        $targetRoom = Room::findOrFail($data['room_id']);
        abort_unless($request->user()->canManageCinema((int) $targetRoom->cinema_id), 403);
        DB::transaction(function () use ($data, $showtime) {
            $room = Room::whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            $movie = Movie::whereKey($data['movie_id'])->lockForUpdate()->firstOrFail();
            $lockedShowtime = Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();
            if ($lockedShowtime->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'showtime' => 'Suất chiếu đã có đơn đặt vé. Không thể thay đổi phim, phòng hoặc thời gian để bảo toàn lịch sử.',
                ]);
            }

            $this->ensureFormatCompatibility($data, $movie, $room);
            $this->ensureRoomIsAvailable($data['room_id'], $data['starts_at'], $data['ends_at'], $lockedShowtime->id);
            $lockedShowtime->update($data);
        });

        return redirect()
            ->route('admin.showtimes.index')
            ->with('success', 'Cập nhật suất chiếu thành công!');
    }

    public function destroy(Showtime $showtime)
    {
        abort_unless(request()->user()->canManageCinema((int) $showtime->room->cinema_id), 403);
        $action = DB::transaction(function () use ($showtime) {
            $lockedShowtime = Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();
            if ($lockedShowtime->bookings()->where('status', 'confirmed')->exists()) {
                throw ValidationException::withMessages([
                    'showtime' => 'Suất chiếu có vé đã xác nhận. Hãy xử lý hoàn tiền/thông báo khách trước khi hủy.',
                ]);
            }

            if (! $lockedShowtime->bookings()->exists()) {
                $lockedShowtime->delete();

                return 'deleted';
            }

            $lockedShowtime->bookings()
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'payment_status' => 'cancelled',
                ]);
            $lockedShowtime->update(['status' => 'cancelled']);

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
            'starts_at' => 'required|date|after:now',
            'ends_at' => 'nullable|date|after:starts_at',
            'price' => 'nullable|numeric|min:0|max:99999999.99',
            'vip_price' => 'nullable|numeric|min:0|max:99999999.99',
            'couple_price' => 'nullable|numeric|min:0|max:99999999.99',
            'status' => 'required|in:scheduled,cancelled',
            'format_id' => 'required|integer|exists:formats,id,is_active,1',
            'is_special' => 'nullable|boolean',
        ], [
            'starts_at.after' => 'Thời gian bắt đầu phải sau thời điểm hiện tại. Vui lòng chọn giờ chiếu sắp tới.',
        ], [
            'starts_at' => 'thời gian bắt đầu',
        ]);
        unset($data['starts_on'], $data['starts_time']);

        $movie = Movie::with('format')->findOrFail($data['movie_id']);
        $room = Room::with(['cinema', 'format'])->findOrFail($data['room_id']);
        $format = Format::findOrFail($data['format_id']);

        if (! $room->is_active || ! $room->cinema?->is_active) {
            throw ValidationException::withMessages([
                'room_id' => 'Phòng chiếu hoặc rạp hiện không hoạt động.',
            ]);
        }

        if (
            $movie->status === 'inactive'
            || ! $format->is_active
            || ! in_array($format->slug, ['2d', '3d', 'imax'], true)
            || (int) $movie->format_id !== (int) $format->id
            || (int) $room->format_id !== (int) $format->id
        ) {
            throw ValidationException::withMessages([
                'room_id' => 'Phòng chiếu phải có cùng định dạng với phim ('.$movie->format?->name.').',
            ]);
        }

        $data['ends_at'] = Carbon::parse($data['starts_at'])
            ->addMinutes((int) $movie->duration)
            ->toDateTimeString();
        $data['price'] = $data['price'] ?? 80000;
        $data['vip_price'] = $data['vip_price'] ?? 100000;
        $data['couple_price'] = $data['couple_price'] ?? 160000;
        $data['is_special'] = (bool) ($data['is_special'] ?? false);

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
                'starts_at' =>
                    'Phòng này đã có suất chiếu trùng thời gian. Vui lòng chọn giờ khác.',
            ]);
        }
    }

    private function ensureFormatCompatibility(array $data, Movie $movie, Room $room): void
    {
        $movie->load('format');
        $room->load(['cinema', 'format']);
        $format = Format::whereKey($data['format_id'])->firstOrFail();

        if (
            $movie->status === 'inactive'
            || ! $format->is_active
            || ! in_array($format->slug, ['2d', '3d', 'imax'], true)
            || ! $room->is_active
            || ! $room->cinema?->is_active
            || (int) $movie->format_id !== (int) $format->id
            || (int) $room->format_id !== (int) $format->id
        ) {
            throw ValidationException::withMessages([
                'room_id' => 'Phòng chiếu phải có cùng định dạng với phim ('.$movie->format?->name.').',
            ]);
        }
    }
}