<?php

namespace App\Http\Controllers;

use App\Models\Showtime;
use App\Services\Booking\CustomerSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Thanh "Đặt vé nhanh" ở trang chủ: chọn phim → rạp → ngày → suất, mỗi bước chỉ
 * hiện những lựa chọn còn suất chiếu thật để khách không chọn vào ô trống.
 */
class QuickBookingController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'movie_id' => ['nullable', 'integer'],
            'cinema_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $movieId = $filters['movie_id'] ?? null;
        $cinemaId = $filters['cinema_id'] ?? null;
        $date = $filters['date'] ?? null;

        $response = ['cinemas' => [], 'dates' => [], 'showtimes' => []];

        if (! $movieId) {
            return response()->json($response);
        }

        $forMovie = CustomerSchedule::query(['movie_id' => $movieId]);

        $response['cinemas'] = (clone $forMovie)
            ->with('room.cinema:id,name')
            ->get(['id', 'room_id'])
            ->map(fn (Showtime $showtime) => $showtime->room?->cinema)
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->map(fn ($cinema) => ['id' => $cinema->id, 'name' => $cinema->name])
            ->values();

        if (! $cinemaId) {
            return response()->json($response);
        }

        $forCinema = CustomerSchedule::query(['movie_id' => $movieId, 'cinema_id' => $cinemaId]);

        $response['dates'] = $this->dateOptions(
            (clone $forCinema)
                ->selectRaw('DATE(starts_at) as show_date')
                ->distinct()
                ->orderBy('show_date')
                ->limit(14)
                ->pluck('show_date')
        );

        if (! $date) {
            return response()->json($response);
        }

        $response['showtimes'] = (clone $forCinema)
            ->with(['format', 'room'])
            ->whereDate('starts_at', $date)
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Showtime $showtime) => [
                'id' => $showtime->id,
                'time' => $showtime->starts_at->format('H:i'),
                'format' => $showtime->format?->name,
                'room' => $showtime->room?->name,
                'url' => route('bookings.seats', $showtime),
            ])
            ->values();

        return response()->json($response);
    }

    /**
     * Ngày dạng dễ đọc: "Hôm nay, 16/12", "Ngày mai, 17/12", "Thứ Sáu, 18/12".
     *
     * @return Collection<int, array{value: string, label: string}>
     */
    private function dateOptions(Collection $dates): Collection
    {
        $weekdays = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];

        return $dates->map(function ($value) use ($weekdays) {
            $day = Carbon::parse((string) $value);
            $prefix = match (true) {
                $day->isToday() => 'Hôm nay',
                $day->isTomorrow() => 'Ngày mai',
                default => $weekdays[$day->dayOfWeek],
            };

            return ['value' => $day->toDateString(), 'label' => $prefix.', '.$day->format('d/m')];
        })->values();
    }
}
