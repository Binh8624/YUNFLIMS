<?php

namespace App\Services;

use App\Models\Showtime;
use Carbon\CarbonInterface;

class ShowtimeRules
{
    /**
     * Lý do suất chiếu không còn bán vé (null nếu vẫn bán được).
     * Nên nạp sẵn movie.formats, room.cinema, room.formats và format để tránh truy vấn lặp.
     */
    public static function unavailableMessage(Showtime $showtime): ?string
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
            || ! $showtime->room?->is_active
            || ! $showtime->room->cinema?->is_active
            || ! self::supportsFormat(
                $showtime->movie->supportedFormatIds(),
                $showtime->room->supportedFormatIds(),
                (int) $showtime->format_id
            )
        ) {
            return 'Suất chiếu này không còn mở bán.';
        }

        return null;
    }

    /**
     * Phim có được xếp suất vào thời điểm này không: không xếp cho phim đang ẩn, phim bị cấm chiếu (C)
     * hoặc trước ngày khởi chiếu.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function assertMovieSchedulable(\App\Models\Movie $movie, CarbonInterface $startsAt, string $field = 'movie_id'): void
    {
        $message = match (true) {
            $movie->status === 'inactive' => 'Phim "'.$movie->title.'" đang ẩn, không xếp suất chiếu được.',
            $movie->age_rating === 'C' => 'Phim "'.$movie->title.'" thuộc loại cấm chiếu (C), không xếp suất chiếu được.',
            $movie->release_date !== null && $startsAt->lt(\Illuminate\Support\Carbon::parse($movie->release_date)->startOfDay())
                => 'Phim "'.$movie->title.'" khởi chiếu ngày '.\Illuminate\Support\Carbon::parse($movie->release_date)->format('d/m/Y').', không xếp suất trước ngày này được.',
            default => null,
        };
        if ($message) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => $message]);
        }
    }

    public static function supportsFormat(iterable $movieFormatIds, iterable $roomFormatIds, int $formatId): bool
    {
        return in_array($formatId, is_array($movieFormatIds) ? $movieFormatIds : iterator_to_array($movieFormatIds), false)
            && in_array($formatId, is_array($roomFormatIds) ? $roomFormatIds : iterator_to_array($roomFormatIds), false);
    }

    public static function overlaps(
        CarbonInterface $start,
        CarbonInterface $end,
        CarbonInterface $existingStart,
        CarbonInterface $existingEnd,
        int $cleanupMinutes = 15
    ): bool {
        $blockedEnd = $end->copy()->addMinutes($cleanupMinutes);
        $blockedExistingEnd = $existingEnd->copy()->addMinutes($cleanupMinutes);

        return $start->lt($blockedExistingEnd) && $blockedEnd->gt($existingStart);
    }
}
