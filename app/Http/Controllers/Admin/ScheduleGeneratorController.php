<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Services\CalendarDayService;
use App\Services\PricingHolidayCalendar;
use App\Services\ShowtimeRules;
use App\Services\TicketPriceCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleGeneratorController extends Controller
{
    private const CLEANUP_MINUTES = 15;

    public function index()
    {
        return view('admin.showtimes.auto', [
            'movies' => Movie::with(['format', 'formats'])->where('status', '!=', 'inactive')->orderBy('title')->get(),
            'rooms' => Room::with(['cinema', 'format', 'formats'])
                ->where('is_active', true)
                ->when(! request()->user()->managesAllCinemas(), fn ($query) => $query->whereIn('cinema_id', request()->user()->assignedCinemaIds()))
                ->whereHas('cinema', fn ($query) => $query->where('is_active', true))
                ->orderBy('name')
                ->get(),
            'formats' => Format::whereIn('slug', ['2d', '3d', 'imax'])->where('is_active', true)->orderBy('name')->get(),
            'preview' => session('schedule_preview'),
            'result' => session('schedule_result'),
            'openingTime' => config('cinema.opening_time'),
            'closingTime' => config('cinema.closing_time'),
        ]);
    }

    public function preview(Request $request)
    {
        $data = $this->validated($request);
        $plan = $this->withEstimatedPrices($this->buildPlan($data, $this->roomsFor($data)), (int) $data['format_id']);

        return redirect()->route('admin.showtimes.auto')
            ->withInput()
            ->with('schedule_preview', $plan);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $result = DB::transaction(function () use ($data) {
            $rooms = $this->roomsFor($data, true);
            Movie::whereKey($data['movie_id'])->lockForUpdate()->firstOrFail();

            $plan = $this->buildPlan($data, $rooms, true);
            $basePrices = app(TicketPriceCalculator::class)->basePrices();

            $created = collect($plan['accepted'])->map(fn (array $candidate) => Showtime::create([
                'movie_id' => $data['movie_id'],
                'room_id' => $candidate['room_id'],
                'format_id' => $data['format_id'],
                'starts_at' => $candidate['starts_at'],
                'ends_at' => $candidate['ends_at'],
                // Giá luôn lấy theo bảng giá hiện hành; không nhận giá gửi từ biểu mẫu.
                ...$basePrices,
                'status' => 'scheduled',
            ]))->all();

            return ['created' => $created, 'skipped' => $plan['skipped']];
        });

        if (! $data['daily_fill']) {
            return redirect()->route('admin.showtimes.index')
                ->with(
                    'success',
                    count($result['created']).' suất chiếu được tạo; '.count($result['skipped']).' suất bị bỏ qua.'
                );
        }

        $plan = [
            'accepted' => collect($result['created'])->map(fn (Showtime $showtime) => [
                'room_id' => $showtime->room_id,
                'room_name' => $showtime->room->name,
                'cinema_name' => $showtime->room->cinema->name,
                'starts_at' => $showtime->starts_at->toDateTimeString(),
                'ends_at' => $showtime->ends_at->toDateTimeString(),
            ])->all(),
            'skipped' => $result['skipped'],
            'count' => count($result['created']),
        ];

        return redirect()->route('admin.showtimes.auto')
            ->with('schedule_result', $plan)
            ->with('success', count($result['created']).' suất chiếu được tạo; '.count($result['skipped']).' suất bị bỏ qua.');
    }

    private function validated(Request $request): array
    {
        $rules = [
            'movie_id' => ['required', 'integer', 'exists:movies,id'],
            'format_id' => ['required', 'integer', 'exists:formats,id,is_active,1'],
            'auto_allocate' => ['nullable', 'boolean'],
            'daily_fill' => ['nullable', 'boolean'],
            'starts_on' => ['required', 'date', 'after_or_equal:today', 'before:'.now()->addYear()->toDateString()],
        ];

        if ($request->boolean('daily_fill')) {
            $rules['daily_start_time'] = ['required', 'date_format:H:i'];
            $rules['break_minutes'] = ['required', 'integer', 'min:10', 'max:180'];
            $rules['room_ids'] = ['required', 'array', 'size:1'];
            $rules['room_ids.*'] = ['required', 'integer', 'distinct', 'exists:rooms,id'];
            $rules['auto_allocate'] = ['prohibited'];
        } else {
            $rules['ends_on'] = ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:'.now()->addYear()->toDateString()];
            $rules['times'] = ['required', 'array', 'min:1', 'max:8'];
            $rules['times.*'] = ['required', 'date_format:H:i', 'distinct'];
        }

        if (! $request->boolean('auto_allocate') && ! $request->boolean('daily_fill')) {
            $rules['room_ids'] = ['required', 'array', 'min:1', 'max:10'];
            $rules['room_ids.*'] = ['required', 'integer', 'distinct', 'exists:rooms,id'];
        } elseif ($request->boolean('auto_allocate') && ! $request->boolean('daily_fill')) {
            // Tự chọn phòng: có thể giới hạn trong các phòng đã tích (ví dụ chỉ P1, P2); để trống = mọi phòng phù hợp.
            $rules['room_ids'] = ['nullable', 'array', 'max:50'];
            $rules['room_ids.*'] = ['required', 'integer', 'distinct', 'exists:rooms,id'];
        }

        $data = $request->validate($rules, [
            'daily_start_time.date_format' => 'Giờ bắt đầu phải ghi theo kiểu giờ:phút, ví dụ 09:00.',
            'break_minutes.integer' => 'Khoảng nghỉ phải là số phút nguyên.',
            'break_minutes.min' => 'Khoảng nghỉ giữa hai suất tối thiểu 10 phút để dọn phòng.',
            'break_minutes.max' => 'Khoảng nghỉ không được vượt quá 180 phút.',
            'times.required' => 'Vui lòng chọn ít nhất một giờ chiếu.',
            'room_ids.required' => 'Vui lòng chọn ít nhất một phòng chiếu.',
            'room_ids.size' => 'Chế độ lấp lịch trong ngày chỉ chọn đúng một phòng chiếu.',
            'starts_on.before' => 'Chỉ xếp lịch trong vòng một năm tới.',
            'ends_on.before' => 'Chỉ xếp lịch trong vòng một năm tới.',
        ]);
        $data['daily_fill'] = $request->boolean('daily_fill');
        $data['auto_allocate'] = ! $data['daily_fill'] && $request->boolean('auto_allocate');
        $data['room_ids'] = array_values(array_map('intval', $data['room_ids'] ?? []));

        if ($data['daily_fill']) {
            $data['ends_on'] = $data['starts_on'];
            $data['times'] = [$data['daily_start_time']];
        }

        $days = Carbon::parse($data['starts_on'])->diffInDays(Carbon::parse($data['ends_on'])) + 1;
        $requestedSlotsPerDay = count($data['times'])
            * ($data['auto_allocate'] ? 1 : count($data['room_ids']));
        if ($days > 31 || $days * $requestedSlotsPerDay > 500) {
            throw ValidationException::withMessages([
                'ends_on' => 'Tạo lịch tối đa 31 ngày và 500 khung giờ cùng lúc.',
            ]);
        }

        return $data;
    }

    private function roomsFor(array $data, bool $lockForUpdate = false): Collection
    {
        $user = request()->user();
        // Quản lý chi nhánh chỉ được xếp lịch trong các rạp được phân công.
        $rooms = Room::with(['cinema', 'format', 'formats'])
            ->when(! $user->managesAllCinemas(), fn ($query) => $query->whereIn('cinema_id', $user->assignedCinemaIds()));

        if ($data['auto_allocate']) {
            $rooms
                ->where('is_active', true)
                ->where(fn ($query) => $query
                    ->where('format_id', $data['format_id'])
                    ->orWhereHas('formats', fn ($formats) => $formats->whereKey($data['format_id'])))
                ->whereHas('cinema', fn ($query) => $query->where('is_active', true))
                ->when($data['room_ids'] !== [], fn ($query) => $query->whereIn('id', $data['room_ids']));
        } else {
            $rooms->whereIn('id', $data['room_ids']);
        }

        $result = $rooms
            ->orderBy('id')
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->get();

        // Chọn phòng thủ công ngoài phạm vi rạp được giao: từ chối thay vì bỏ qua âm thầm.
        abort_if(! $data['auto_allocate'] && $result->count() !== count($data['room_ids']), 403);
        if ($data['auto_allocate'] && $data['room_ids'] !== []) {
            $allowed = Room::whereKey($data['room_ids'])
                ->when(! $user->managesAllCinemas(), fn ($query) => $query->whereIn('cinema_id', $user->assignedCinemaIds()))
                ->count();
            abort_if($allowed !== count($data['room_ids']), 403);
        }

        return $result;
    }

    private function buildPlan(array $data, Collection $rooms, bool $lockExisting = false): array
    {
        $movie = Movie::with(['format', 'formats'])->findOrFail($data['movie_id']);
        $format = Format::findOrFail($data['format_id']);

        if (
            $movie->status === 'inactive'
            || ! $format->is_active
            || ! in_array($format->slug, ['2d', '3d', 'imax'], true)
            || ! self::supportsFormat($movie->format_id, $movie->formats, $format->id)
        ) {
            throw ValidationException::withMessages([
                'format_id' => 'Phim này chưa được bật định dạng đã chọn (xem mục Định dạng trong trang sửa phim).',
            ]);
        }

        \App\Services\ShowtimeRules::assertMovieSchedulable($movie, Carbon::parse($data['starts_on'])->startOfDay());

        $compatibleRooms = $rooms->filter(fn (Room $room) => $room->is_active
            && $room->cinema?->is_active
            && self::supportsFormat($room->format_id, $room->formats, $format->id));

        if ($compatibleRooms->isEmpty()) {
            throw ValidationException::withMessages([
                $data['auto_allocate'] ? 'format_id' : 'room_ids' => 'Không có phòng đang hoạt động hỗ trợ định dạng này.',
            ]);
        }
        if (! $data['auto_allocate'] && $compatibleRooms->count() !== $rooms->count()) {
            throw ValidationException::withMessages([
                'room_ids' => 'Một hoặc nhiều phòng đã chọn không hoạt động hoặc không hỗ trợ định dạng này.',
            ]);
        }

        $accepted = [];
        $skipped = [];
        $startDate = Carbon::parse($data['starts_on'])->startOfDay();
        $endDate = Carbon::parse($data['ends_on'])->startOfDay();
        $times = collect($data['times'])->sort()->values();

        if ($data['daily_fill']) {
            return $this->buildDailyPlan(
                $data,
                $compatibleRooms->first(),
                $movie,
                $lockExisting
            );
        }

        $windowStart = Carbon::parse($startDate->toDateString().' '.$times->first())
            ->subMinutes(self::CLEANUP_MINUTES);
        $windowEnd = Carbon::parse($endDate->toDateString().' '.$times->last())
            ->addMinutes((int) $movie->duration + self::CLEANUP_MINUTES);
        $existingShowtimes = Showtime::query()
            ->whereIn('room_id', $compatibleRooms->pluck('id'))
            ->where('status', 'scheduled')
            ->where('starts_at', '<', $windowEnd->toDateTimeString())
            ->where('ends_at', '>', $windowStart->toDateTimeString())
            ->when($lockExisting, fn ($query) => $query->lockForUpdate())
            ->get(['room_id', 'starts_at', 'ends_at']);

        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            foreach ($times as $time) {
                $startsAt = Carbon::parse($date->toDateString().' '.$time);
                $endsAt = $startsAt->copy()->addMinutes((int) $movie->duration);
                if ($startsAt->isPast()) {
                    if ($data['auto_allocate']) {
                        $skipped[] = $this->skippedSlot($startsAt, $endsAt, 'Khung giờ đã qua.');
                    } else {
                        foreach ($compatibleRooms as $room) {
                            $skipped[] = [
                                'room_id' => $room->id,
                                'room_name' => $room->name,
                                'cinema_name' => $room->cinema->name,
                                'starts_at' => $startsAt->toDateTimeString(),
                                'ends_at' => $endsAt->toDateTimeString(),
                                'skip_reason' => 'Khung giờ đã qua.',
                            ];
                        }
                    }

                    continue;
                }

                $assigned = false;
                foreach ($compatibleRooms as $room) {
                    $candidate = [
                        'room_id' => $room->id,
                        'room_name' => $room->name,
                        'cinema_name' => $room->cinema->name,
                        'starts_at' => $startsAt->toDateTimeString(),
                        'ends_at' => $endsAt->toDateTimeString(),
                    ];

                    if ($this->hasConflict($candidate, $accepted, $existingShowtimes)) {
                        if (! $data['auto_allocate']) {
                            $skipped[] = [...$candidate, 'skip_reason' => 'Trùng lịch hoặc chưa đủ thời gian nghỉ.'];
                        }

                        continue;
                    }

                    $accepted[] = $candidate;
                    $assigned = true;
                    if ($data['auto_allocate']) {
                        break;
                    }
                }

                if ($data['auto_allocate'] && ! $assigned) {
                    $skipped[] = $this->skippedSlot($startsAt, $endsAt, 'Không còn phòng tương thích đang trống.');
                }
            }
        }

        return [
            'accepted' => $accepted,
            'skipped' => $skipped,
            'count' => count($accepted),
        ];
    }

    private function buildDailyPlan(
        array $data,
        Room $room,
        Movie $movie,
        bool $lockExisting
    ): array {
        $date = Carbon::parse($data['starts_on'])->startOfDay();
        $openingTime = config('cinema.opening_time');
        $closingTime = config('cinema.closing_time');

        foreach ([$openingTime, $closingTime] as $configuredTime) {
            if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $configuredTime)) {
                throw ValidationException::withMessages([
                    'daily_start_time' => 'Giờ mở cửa hoặc đóng cửa đang cài đặt sai (phải ghi kiểu giờ:phút, ví dụ 08:00). Hãy báo kỹ thuật viên kiểm tra.',
                ]);
            }
        }

        $openingAt = Carbon::parse($date->toDateString().' '.$openingTime);
        $closingAt = Carbon::parse($date->toDateString().' '.$closingTime);
        $startsAt = Carbon::parse($date->toDateString().' '.$data['daily_start_time']);

        if ($closingAt->lte($openingAt)) {
            throw ValidationException::withMessages([
                'starts_on' => 'Giờ đóng cửa phải sau giờ mở cửa trong cấu hình rạp.',
            ]);
        }

        if ($startsAt->lt($openingAt)) {
            throw ValidationException::withMessages([
                'daily_start_time' => 'Giờ bắt đầu không được trước giờ mở cửa '.$openingTime.'.',
            ]);
        }

        $duration = (int) $movie->duration;
        if ($duration < 1) {
            throw ValidationException::withMessages([
                'movie_id' => 'Thời lượng phim phải lớn hơn 0 phút để tạo lịch tự động.',
            ]);
        }

        $breakMinutes = (int) $data['break_minutes'];
        $existingShowtimes = Showtime::query()
            ->where('room_id', $room->id)
            ->where('status', 'scheduled')
            ->where('starts_at', '<', $closingAt->toDateTimeString())
            ->where('ends_at', '>', $startsAt->toDateTimeString())
            ->when($lockExisting, fn ($query) => $query->lockForUpdate())
            ->get(['room_id', 'starts_at', 'ends_at']);
        $accepted = [];
        $skipped = [];
        $slotCount = 0;

        if ($startsAt->gte($closingAt)) {
            $endsAt = $startsAt->copy()->addMinutes($duration);

            return [
                'accepted' => [],
                'skipped' => [[
                    'room_id' => $room->id,
                    'room_name' => $room->name,
                    'cinema_name' => $room->cinema->name,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $endsAt->toDateTimeString(),
                    'skip_reason' => 'Giờ bắt đầu không nằm trong giờ hoạt động của rạp (đóng cửa lúc '.$closingTime.').',
                ]],
                'count' => 0,
            ];
        }

        while ($startsAt->lt($closingAt)) {
            $endsAt = $startsAt->copy()->addMinutes($duration);
            $candidate = [
                'room_id' => $room->id,
                'room_name' => $room->name,
                'cinema_name' => $room->cinema->name,
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $endsAt->toDateTimeString(),
            ];

            if ($endsAt->gt($closingAt)) {
                $skipped[] = [...$candidate, 'skip_reason' => 'Suất chiếu vượt quá giờ đóng cửa '.$closingTime.'.'];
                break;
            }

            if (++$slotCount > 500) {
                throw ValidationException::withMessages([
                    'break_minutes' => 'Kế hoạch vượt quá 500 suất chiếu. Hãy tăng thời lượng nghỉ hoặc điều chỉnh giờ bắt đầu.',
                ]);
            }

            if ($startsAt->isPast()) {
                $skipped[] = [...$candidate, 'skip_reason' => 'Khung giờ đã qua.'];
            } elseif ($this->hasConflict($candidate, $accepted, $existingShowtimes, $breakMinutes)) {
                $skipped[] = [...$candidate, 'skip_reason' => 'Trùng lịch với suất chiếu hiện có hoặc chưa đủ thời gian nghỉ.'];
            } else {
                $accepted[] = $candidate;
            }

            $startsAt = self::roundUpToFiveMinutes($endsAt->addMinutes($breakMinutes));
        }

        return [
            'accepted' => $accepted,
            'skipped' => $skipped,
            'count' => count($accepted),
        ];
    }

    /** Định dạng chính hoặc một trong các định dạng được tích thêm (phim/phòng). */
    private static function supportsFormat(?int $primaryFormatId, Collection $formats, int $formatId): bool
    {
        return (int) $primaryFormatId === $formatId || $formats->contains('id', $formatId);
    }

    /** Giờ chiếu tròn 5 phút (11:58 -> 12:00) cho khách dễ nhớ. */
    private static function roundUpToFiveMinutes(Carbon $time): Carbon
    {
        $time->second(0);
        $remainder = $time->minute % 5;

        return $remainder === 0 ? $time : $time->addMinutes(5 - $remainder);
    }

    private function hasConflict(
        array $candidate,
        array $accepted,
        Collection $existingShowtimes,
        int $cleanupMinutes = self::CLEANUP_MINUTES
    ): bool
    {
        $conflictsWithDatabase = $existingShowtimes->contains(fn (Showtime $existing) => (int) $existing->room_id === (int) $candidate['room_id']
            && ShowtimeRules::overlaps(
                Carbon::parse($candidate['starts_at']),
                Carbon::parse($candidate['ends_at']),
                Carbon::parse($existing->starts_at),
                Carbon::parse($existing->ends_at),
                $cleanupMinutes
            ));

        if ($conflictsWithDatabase) {
            return true;
        }

        return collect($accepted)->contains(fn (array $existing) => $existing['room_id'] === $candidate['room_id']
            && ShowtimeRules::overlaps(
                Carbon::parse($candidate['starts_at']),
                Carbon::parse($candidate['ends_at']),
                Carbon::parse($existing['starts_at']),
                Carbon::parse($existing['ends_at']),
                $cleanupMinutes
            ));
    }

    /** Thêm giá dự kiến (theo bảng giá và quy tắc giá) cho từng suất có thể tạo, chỉ để xem. */
    private function withEstimatedPrices(array $plan, int $formatId): array
    {
        $calculator = app(TicketPriceCalculator::class);
        $holidays = app(PricingHolidayCalendar::class);
        $calendar = app(CalendarDayService::class);
        $cache = [];

        $plan['accepted'] = array_map(function (array $slot) use ($calculator, $holidays, $calendar, $formatId, &$cache) {
            $startsAt = Carbon::parse($slot['starts_at']);
            $key = $startsAt->format('Y-m-d H:i');
            $cache[$key] ??= [
                'prices' => $calculator->estimateForSlot($startsAt, $formatId),
                'day_label' => $holidays->isHoliday($startsAt) ? 'Ngày lễ' : ($calendar->isWeekend($startsAt) ? 'Cuối tuần' : 'Ngày thường'),
            ];

            return $slot + $cache[$key];
        }, $plan['accepted']);

        return $plan;
    }

    private function skippedSlot(Carbon $startsAt, Carbon $endsAt, string $reason): array
    {
        return [
            'room_id' => null,
            'room_name' => '—',
            'cinema_name' => '—',
            'starts_at' => $startsAt->toDateTimeString(),
            'ends_at' => $endsAt->toDateTimeString(),
            'skip_reason' => $reason,
        ];
    }
}
