<?php

namespace App\Services;

use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ShowtimeAvailabilityService
{
    private const FIRST_START_TIME = '08:00';

    private const LAST_START_TIME = '23:00';

    private const SLOT_INTERVAL_MINUTES = 15;

    private const CLEANUP_MINUTES = 15;

    public function availableSlots(
        Movie $movie,
        Room $room,
        string $date,
        ?int $ignoreShowtimeId = null
    ): Collection {
        $timezone = config('app.timezone', 'Asia/Ho_Chi_Minh');
        $firstStart = Carbon::parse($date.' '.self::FIRST_START_TIME, $timezone);
        $lastStart = Carbon::parse($date.' '.self::LAST_START_TIME, $timezone);
        $duration = (int) $movie->duration;

        $existingShowtimes = Showtime::query()
            ->where('room_id', $room->id)
            ->where('status', 'scheduled')
            ->where('starts_at', '<', $lastStart->copy()->addMinutes(
                $duration + self::CLEANUP_MINUTES
            ))
            ->where('ends_at', '>', $firstStart->copy()->subMinutes(self::CLEANUP_MINUTES))
            ->when(
                $ignoreShowtimeId,
                fn ($query) => $query->where('id', '!=', $ignoreShowtimeId)
            )
            ->get(['id', 'starts_at', 'ends_at']);

        $slots = collect();

        for (
            $startsAt = $firstStart->copy();
            $startsAt->lte($lastStart);
            $startsAt->addMinutes(self::SLOT_INTERVAL_MINUTES)
        ) {
            if ($startsAt->isPast()) {
                continue;
            }

            $endsAt = $startsAt->copy()->addMinutes($duration);
            $hasConflict = $existingShowtimes->contains(
                fn (Showtime $showtime) => ShowtimeRules::overlaps(
                    $startsAt,
                    $endsAt,
                    $showtime->starts_at,
                    $showtime->ends_at,
                    self::CLEANUP_MINUTES
                )
            );

            if (! $hasConflict) {
                $slots->push([
                    'time' => $startsAt->format('H:i'),
                    'end_time' => $endsAt->format('H:i'),
                ]);
            }
        }

        return $slots;
    }
}
