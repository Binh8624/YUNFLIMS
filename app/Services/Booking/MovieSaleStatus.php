<?php

namespace App\Services\Booking;

use App\Models\Movie;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Phim nào đang mở bán vé và suất gần nhất là lúc nào, theo đúng danh sách suất khách đặt được
 * (CustomerSchedule). Cả trang chỉ hỏi cơ sở dữ liệu một lần, dù có bao nhiêu thẻ phim.
 */
class MovieSaleStatus
{
    private const REQUEST_KEY = 'yunflims.next_showtimes';

    /** @return Collection<int, string> [mã phim => giờ bắt đầu của suất gần nhất] */
    public static function nextShowtimes(): Collection
    {
        $request = request();

        if (! $request->attributes->has(self::REQUEST_KEY)) {
            $request->attributes->set(self::REQUEST_KEY, CustomerSchedule::query()
                ->selectRaw('movie_id, MIN(starts_at) AS next_at')
                ->groupBy('movie_id')
                ->toBase()
                ->pluck('next_at', 'movie_id'));
        }

        return $request->attributes->get(self::REQUEST_KEY);
    }

    public static function nextFor(Movie $movie): ?Carbon
    {
        $next = self::nextShowtimes()->get($movie->getKey());

        return $next === null ? null : Carbon::parse($next);
    }

    /** Ví dụ "19:30 hôm nay", "09:00 ngày mai", "14:00 Thứ bảy, 26/12". */
    public static function label(Carbon $startsAt): string
    {
        return $startsAt->format('H:i').' '.self::dayLabel($startsAt);
    }

    /** Ví dụ "hôm nay", "ngày mai", "Thứ bảy, 26/12". */
    public static function dayLabel(Carbon $startsAt): string
    {
        return match (true) {
            $startsAt->isToday() => 'hôm nay',
            $startsAt->isTomorrow() => 'ngày mai',
            default => \Illuminate\Support\Str::ucfirst($startsAt->copy()->locale('vi')->isoFormat('dddd')).', '.$startsAt->format('d/m'),
        };
    }
}
