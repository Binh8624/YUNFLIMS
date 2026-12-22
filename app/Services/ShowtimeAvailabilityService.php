<?php

namespace App\Services;

use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ShowtimeAvailabilityService
{
    private const SLOT_INTERVAL_MINUTES = 15;

    private const CLEANUP_MINUTES = 15;

    public function availableSlots(
        Movie $movie,
        Room $room,
        string $date,
        ?int $ignoreShowtimeId = null
    ): Collection {
        $timezone = config('app.timezone', 'Asia/Ho_Chi_Minh');
        // Giờ bắt đầu sớm nhất / muộn nhất trong ngày (đổi trong config/cinema.php hoặc .env).
        // Suất công chiếu nửa đêm: đặt SHOWTIME_FIRST_START=00:00 rồi chọn ngày hôm sau.
        $firstStart = Carbon::parse($date.' '.self::time(config('cinema.first_showtime_start'), '08:00'), $timezone);
        $lastStart = Carbon::parse($date.' '.self::time(config('cinema.last_showtime_start'), '23:45'), $timezone);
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

    private static function time(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $fallback;
    }
}
