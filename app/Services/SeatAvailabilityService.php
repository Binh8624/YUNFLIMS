<?php

namespace App\Services;

use App\Models\BookingSeat;
use App\Models\Payment;

class SeatAvailabilityService
{
    /**
     * @return array<int, int>
     */
    public function occupiedSeatIds(int $showtimeId): array
    {
        return BookingSeat::query()
            ->where('showtime_id', $showtimeId)
            ->whereNull('released_at')
            ->whereHas('booking', fn ($query) => $query
                ->where('status', 'confirmed')
                ->orWhere(fn ($pending) => $pending
                    ->where('status', 'pending')
                    ->where(fn ($hold) => $hold
                        ->where('hold_expires_at', '>', now())
                        ->orWhereHas('payments', fn ($payments) => $payments
                            ->where('status', Payment::STATUS_PENDING)))))
            ->pluck('seat_id')
            ->map(fn ($seatId) => (int) $seatId)
            ->all();
    }
}
