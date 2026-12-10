<?php

namespace App\Services\Booking;

use App\Models\BookingSeat;

/**
 * Trạng thái ghế của một suất chiếu: ghế "booked" (đơn đã xác nhận) hoặc
 * "held" (đơn đang giữ còn hạn). Ghế đã được trả (released_at) không tính.
 */
class SeatOccupancy
{
    /** @return array<int, int> */
    public function occupiedSeatIds(int $showtimeId, ?int $exceptBookingId = null): array
    {
        return array_map('intval', array_keys($this->statuses($showtimeId, $exceptBookingId)));
    }

    /** @return array<int, string> seat_id => 'booked' | 'held' */
    public function statuses(int $showtimeId, ?int $exceptBookingId = null): array
    {
        return BookingSeat::query()
            ->where('showtime_id', $showtimeId)
            ->whereNull('released_at')
            ->whereHas('booking', fn ($query) => $query
                ->occupyingSeats()
                ->when($exceptBookingId, fn ($query) => $query->whereKeyNot($exceptBookingId)))
            ->with('booking:id,status')
            ->get(['seat_id', 'booking_id'])
            ->mapWithKeys(fn (BookingSeat $bookingSeat) => [
                (int) $bookingSeat->seat_id => $bookingSeat->booking->status === 'confirmed' ? 'booked' : 'held',
            ])
            ->all();
    }
}
