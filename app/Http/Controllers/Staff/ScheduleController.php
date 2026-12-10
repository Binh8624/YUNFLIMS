<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Services\Booking\SeatOccupancy;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Tra cứu lịch chiếu và xem sơ đồ ghế (chỉ đọc) trong các rạp được phân công. */
class ScheduleController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date'],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
        ]);
        $date = isset($filters['date']) ? Carbon::parse($filters['date']) : today();
        $cinemaIds = $request->user()->assignedCinemaIds();

        $showtimes = Showtime::query()
            ->whereDate('starts_at', $date)
            ->whereHas('room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->when($filters['movie_id'] ?? null, fn ($query, $movieId) => $query->where('movie_id', $movieId))
            ->when($filters['room_id'] ?? null, fn ($query, $roomId) => $query->where('room_id', $roomId))
            ->with(['movie', 'format', 'room.cinema'])
            ->withCount(['bookingSeats as sold_seats_count' => fn ($query) => $query
                ->whereNull('released_at')
                ->whereHas('booking', fn ($booking) => $booking->where('payment_status', 'paid'))])
            ->withCount(['bookingSeats as held_seats_count' => fn ($query) => $query
                ->whereNull('released_at')
                ->whereHas('booking', fn ($booking) => $booking->where('status', 'pending'))])
            ->orderBy('starts_at')
            ->get();
        $capacities = Seat::query()
            ->whereIn('room_id', $showtimes->pluck('room_id')->unique())
            ->where('is_active', true)
            ->selectRaw('room_id, count(*) as total')
            ->groupBy('room_id')
            ->pluck('total', 'room_id');

        $rooms = Room::query()->whereIn('cinema_id', $cinemaIds)->with('cinema')->orderBy('cinema_id')->orderBy('name')->get();
        $movies = Movie::query()
            ->whereHas('showtimes', fn ($query) => $query
                ->whereDate('starts_at', $date)
                ->whereHas('room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds)))
            ->orderBy('title')
            ->get(['id', 'title']);

        return view('staff.schedule.index', compact('showtimes', 'capacities', 'rooms', 'movies', 'filters', 'date'));
    }

    public function seats(Request $request, Showtime $showtime, SeatOccupancy $occupancy)
    {
        $showtime->load(['movie', 'format', 'room.cinema']);
        abort_unless(
            $showtime->room?->cinema_id && $request->user()->canAccessCinema((int) $showtime->room->cinema_id),
            403,
            'Suất chiếu không thuộc rạp được phân công.'
        );

        $statuses = $occupancy->statuses((int) $showtime->id);
        $seats = Seat::query()
            ->where('room_id', $showtime->room_id)
            ->orderBy('row_number')
            ->orderBy('seat_number')
            ->get()
            ->map(fn (Seat $seat) => [
                'id' => $seat->id,
                'code' => $seat->seat_code ?: chr(64 + (int) $seat->row_number).$seat->seat_number,
                'row' => (int) $seat->row_number,
                'type' => $seat->seat_type,
                'status' => ! $seat->is_active ? 'inactive' : ($statuses[$seat->id] ?? 'available'),
            ]);

        if ($request->expectsJson()) {
            return response()->json(['seats' => $seats->values()]);
        }

        $rows = $seats->groupBy('row');

        return view('staff.schedule.seats', compact('showtime', 'rows', 'seats'));
    }
}
