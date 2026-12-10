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
