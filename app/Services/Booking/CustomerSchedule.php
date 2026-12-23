<?php

namespace App\Services\Booking;

use App\Models\Showtime;
use App\Support\MovieGenres;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Các suất chiếu khách được phép thấy và đặt: suất còn trong tương lai, phim đang
 * hiển thị, phòng/rạp đang hoạt động và định dạng khớp phim lẫn phòng.
 * Dùng chung cho trang lịch chiếu và thanh "Đặt vé nhanh" ở trang chủ.
 */
class CustomerSchedule
{
    /**
     * @param  array{search?: string|null, movie_id?: int|string|null, genre?: string|null, format?: string|null, city?: string|null, cinema_id?: int|string|null}  $filters
     */
    public static function query(array $filters = []): Builder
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
                    ->supportsShowtimeFormat();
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
                    ->supportsShowtimeFormat()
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

    /**
     * Các suất trong ngày chiếu gần nhất của từng phim, để khách bấm thẳng vào giờ chiếu.
     *
     * @param  Collection<int, int>  $movieIds
     * @return Collection<int, Collection<int, Showtime>> [mã phim => các suất theo giờ]
     */
    public static function nearestDay(Collection $movieIds, int $perMovie = 4): Collection
    {
        if ($movieIds->isEmpty()) {
            return collect();
        }

        return self::query()
            ->whereIn('movie_id', $movieIds->all())
            ->where('starts_at', '<', now()->addDays(14)->endOfDay())
            ->with('room.cinema')
            ->orderBy('starts_at')
            ->get()
            ->groupBy('movie_id')
            ->map(fn (Collection $showtimes) => $showtimes
                ->filter(fn (Showtime $showtime) => $showtime->starts_at->isSameDay($showtimes->first()->starts_at))
                ->take($perMovie)
                ->values());
    }
}
