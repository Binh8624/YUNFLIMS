<?php

namespace App\Services\Booking;

use App\Models\BookingSeat;
use App\Models\Room;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Vé của khách nằm trên ghế bị khóa (ghế hỏng). Vé được giữ nguyên; danh sách này để quầy
 * đổi ghế cho khách khi khách tới.
 */
class LockedSeatBookings
{
    /** Vé còn hiệu lực ở các suất chưa kết thúc. */
    private function upcoming(): Builder
    {
        return BookingSeat::query()
            ->whereNull('released_at')
            ->where(fn ($query) => $query->whereNull('ticket_status')->orWhere('ticket_status', '!=', 'cancelled'))
            ->whereHas('booking', fn ($booking) => $booking->whereIn('status', ['pending', 'confirmed']))
            ->whereHas('showtime', fn ($showtime) => $showtime->where('status', 'scheduled')->where('ends_at', '>', now()))
            ->with(['seat', 'booking.user', 'showtime.movie'])
            ->join('showtimes', 'showtimes.id', '=', 'booking_seats.showtime_id')
            ->orderBy('showtimes.starts_at')
            ->select('booking_seats.*');
    }

    /** Vé sắp tới trên một ghế: dùng để cảnh báo trước khi khóa ghế. */
    public function forSeat(Seat $seat): Collection
    {
        return $this->upcoming()->where('booking_seats.seat_id', $seat->id)->get();
    }

    /** Vé sắp tới trên mọi ghế đang khóa của phòng: danh sách cho quầy. */
    public function forRoom(Room $room): Collection
    {
        return $this->upcoming()
            ->whereHas('seat', fn ($seat) => $seat->where('room_id', $room->id)->where('is_active', false))
            ->get();
    }

    /** Dòng mô tả ngắn cho cảnh báo / danh sách. */
    public static function describe(BookingSeat $bookingSeat): array
    {
        return [
            'booking_id' => $bookingSeat->booking_id,
            'booking_code' => $bookingSeat->booking->booking_code,
            'customer' => $bookingSeat->booking->user?->name ?? 'Khách mua tại quầy',
            'seat' => $bookingSeat->seat->seat_code,
            'showtime' => $bookingSeat->showtime->starts_at->format('H:i d/m/Y'),
            'movie' => $bookingSeat->showtime->movie->title,
            'paid' => $bookingSeat->booking->isPaid(),
        ];
    }
}
