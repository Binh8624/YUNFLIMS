<?php

namespace Tests\Feature;

use App\Models\Showtime;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/** Khóa từng ghế (ghế hỏng) kể cả trong ngày có suất chiếu, có cảnh báo khi ghế đã có khách đặt. */
class SeatLockWarningTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        return $admin;
    }

    private function addShowtimeToday(Showtime $base): void
    {
        $today = now(config('app.timezone'))->setTime(23, 0);
        Showtime::create([
            'movie_id' => $base->movie_id,
            'room_id' => $base->room_id,
            'format_id' => $base->format_id,
            'starts_at' => $today,
            'ends_at' => $today->copy()->addMinutes(55),
            'price' => 80000,
            'status' => 'scheduled',
        ]);
    }

    public function test_locking_a_booked_seat_warns_first_and_keeps_the_ticket(): void
    {
        $booking = $this->makeBooking();
        $room = $booking->showtime->room;
        $this->addShowtimeToday($booking->showtime);
        $bookedSeat = $booking->bookingSeats()->first()->seat;
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch(route('admin.rooms.seats.toggle', [$room, $bookedSeat]), ['is_active' => 0])
            ->assertRedirect(route('admin.rooms.seats.index', $room))
            ->assertSessionHas('seat_lock_warning', fn ($warning) => $warning['seat_id'] === $bookedSeat->id
                && count($warning['tickets']) === 1
                && $warning['tickets'][0]['booking_code'] === $booking->booking_code);
        $this->assertTrue((bool) $bookedSeat->fresh()->is_active, 'Chưa xác nhận thì chưa khóa');

        $this->actingAs($admin)
            ->patch(route('admin.rooms.seats.toggle', [$room, $bookedSeat]), ['is_active' => 0, 'confirm' => 1])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertFalse((bool) $bookedSeat->fresh()->is_active);
        $this->assertSame('pending', $booking->fresh()->status, 'Vé của khách giữ nguyên');
        $this->assertSame(2, $booking->bookingSeats()->whereNull('released_at')->count());

        $this->actingAs($admin)
            ->get(route('admin.rooms.seats.index', $room))
            ->assertOk()
            ->assertSee('Khách đang có vé trên ghế đã ngưng bán')
            ->assertSee($booking->booking_code)
            ->assertSee('Chưa sửa được sơ đồ phòng hôm nay');

        $this->actingAs($admin)
            ->patch(route('admin.rooms.seats.toggle', [$room, $bookedSeat]), ['is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue((bool) $bookedSeat->fresh()->is_active);
    }

    public function test_free_seat_locks_immediately_even_on_a_showtime_day(): void
    {
        $booking = $this->makeBooking();
        $room = $booking->showtime->room;
        $this->addShowtimeToday($booking->showtime);
        $bookedIds = $booking->bookingSeats()->pluck('seat_id');
        $freeSeat = $room->seats()->whereNotIn('id', $bookedIds)->first();

        $this->actingAs($this->admin())
            ->patch(route('admin.rooms.seats.toggle', [$room, $freeSeat]), ['is_active' => 0])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('seat_lock_warning');
        $this->assertFalse((bool) $freeSeat->fresh()->is_active);

        // Khách không chọn được ghế đã khóa.
        $this->actingAs($booking->user)
            ->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$freeSeat->id]])
            ->assertJson(['valid' => false]);
    }

    public function test_finished_or_cancelled_showtimes_today_do_not_block_editing_the_seat_map(): void
    {
        $booking = $this->makeBooking();
        $base = $booking->showtime;
        $room = $base->room;
        $now = now(config('app.timezone'));
        // Suất sáng nay đã chiếu xong.
        Showtime::create([
            'movie_id' => $base->movie_id, 'room_id' => $room->id, 'format_id' => $base->format_id,
            'starts_at' => $now->copy()->subHours(3), 'ends_at' => $now->copy()->subHours(1),
            'price' => 80000, 'status' => 'scheduled',
        ]);
        // Suất tối nay đã bị hủy.
        Showtime::create([
            'movie_id' => $base->movie_id, 'room_id' => $room->id, 'format_id' => $base->format_id,
            'starts_at' => $now->copy()->endOfDay()->subMinutes(5), 'ends_at' => $now->copy()->endOfDay()->addHour(),
            'price' => 80000, 'status' => 'cancelled',
        ]);

        $this->assertFalse($room->fresh()->hasShowtimeToday());
        $this->actingAs($this->admin())
            ->get(route('admin.rooms.seats.index', $room))
            ->assertOk()
            ->assertDontSee('Chưa sửa được sơ đồ phòng hôm nay');
        $free = $room->seats()->whereNotIn('id', $booking->bookingSeats()->pluck('seat_id'))->first();
        $this->actingAs($this->admin())
            ->delete(route('admin.rooms.seats.destroy', [$room, $free]))
            ->assertSessionHasNoErrors();
        $this->assertNull($free->fresh());
    }

    public function test_branch_manager_of_another_cinema_cannot_lock_seats(): void
    {
        $booking = $this->makeBooking();
        $room = $booking->showtime->room;
        $seat = $room->seats()->first();
        $manager = User::factory()->create();
        $manager->forceFill(['is_active' => true, 'role' => User::ROLE_BRANCH_MANAGER])->save();

        $this->actingAs($manager)
            ->patch(route('admin.rooms.seats.toggle', [$room, $seat]), ['is_active' => 0, 'confirm' => 1])
            ->assertForbidden();
        $this->assertTrue((bool) $seat->fresh()->is_active);
    }
}
