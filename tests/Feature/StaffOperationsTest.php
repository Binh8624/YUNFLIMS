<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class StaffOperationsTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function staff(string $role, Booking $booking): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->forceFill(['is_active' => true])->save();
        $user->cinemas()->sync([$booking->showtime->room->cinema_id]);

        return $user;
    }

    /** Đơn đã thanh toán và khách đã nhận vé giấy tại quầy (cửa phòng chiếu chỉ nhận vé giấy). */
    private function confirm(Booking $booking): Booking
    {
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'tickets_printed_at' => now()]);

        return $booking->fresh();
    }

    private function scan(User $user, string $code, string $type = 'ticket', ?int $showtimeId = null)
    {
        return $this->actingAs($user)->postJson(route('staff.scanner.scan'), [
            'code' => $code,
            'scan_type' => $type,
            'showtime_id' => $showtimeId,
        ]);
    }

    public function test_staff_cancel_of_unpaid_booking_requires_and_stores_reason(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);

        $this->actingAs($seller)->post(route('staff.bookings.cancel', $booking))->assertSessionHasErrors('reason');
        $this->assertSame('pending', $booking->fresh()->status);

        $this->actingAs($seller)
            ->post(route('staff.bookings.cancel', $booking), ['reason' => 'Khách đổi ý tại quầy'])
            ->assertRedirect(route('staff.bookings.show', $booking));

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('Khách đổi ý tại quầy', $booking->cancel_reason);
        $this->assertSame($seller->id, $booking->cancelled_by);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertSame(0, BookingSeat::where('booking_id', $booking->id)->whereNull('released_at')->count());
        $this->assertTrue(AdminActivityLog::where('action', 'staff.bookings.cancel')->where('subject_id', (string) $booking->id)->exists());
    }

    public function test_staff_cannot_cancel_paid_booking(): void
    {
        $booking = $this->confirm($this->makeBooking());
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);

        $this->actingAs($seller)
            ->post(route('staff.bookings.cancel', $booking), ['reason' => 'Thử hủy'])
            ->assertSessionHasErrors();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_reprint_only_for_paid_bookings_and_is_logged(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);

        $this->actingAs($seller)->post(route('staff.bookings.reprint', $booking))->assertSessionHasErrors('booking');

        $this->confirm($booking);
        // In lại đi qua trang quầy vé, mỗi lần in lại đều được ghi lại.
        $this->actingAs($seller)
            ->post(route('staff.bookings.reprint', $booking))
            ->assertRedirect(route('staff.bookings.issue', $booking));
        $this->actingAs($seller)
            ->post(route('staff.bookings.issue.store', $booking))
            ->assertRedirect(route('staff.bookings.issue', $booking))
            ->assertSessionHas('print_tickets', true);
        $this->assertSame(1, AdminActivityLog::where('action', 'staff.tickets.reprint')->count());
    }

    public function test_staff_can_search_booking_by_customer_account_phone(): void
    {
        $booking = $this->makeBooking();
        $booking->user->update(['phone' => '0912345678']);
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);

        $this->actingAs($seller)
            ->get(route('staff.bookings.index', ['search' => '0912345678']))
            ->assertOk()
            ->assertSee($booking->booking_code);
    }

    public function test_schedule_and_read_only_seat_map_are_scoped_to_assigned_cinema(): void
    {
        $booking = $this->makeBooking();
        $checker = $this->staff(User::ROLE_TICKET_CHECKER, $booking);
        $showtime = $booking->showtime;
        $other = $this->makeBooking();

        $this->actingAs($checker)
            ->get(route('staff.schedule', ['date' => $showtime->starts_at->toDateString()]))
            ->assertOk()
            ->assertSee($showtime->movie->title)
            ->assertDontSee($other->showtime->movie->title);

        $this->actingAs($checker)
            ->getJson(route('staff.schedule.seats', $showtime))
            ->assertOk()
            ->assertJsonPath('seats.0.status', 'held')
            ->assertJsonPath('seats.2.status', 'available');
        $this->actingAs($checker)->get(route('staff.schedule.seats', $showtime))->assertOk()->assertSee('CHỈ XEM');
        $this->actingAs($checker)->get(route('staff.schedule.seats', $other->showtime))->assertForbidden();
    }

    public function test_sellers_and_checkers_cannot_open_admin_reports_or_dashboard(): void
    {
        $booking = $this->makeBooking();
        foreach ([User::ROLE_TICKET_SELLER, User::ROLE_TICKET_CHECKER] as $role) {
            $staff = $this->staff($role, $booking);
            $this->actingAs($staff)->get(route('admin.dashboard'))->assertForbidden();
            $this->actingAs($staff)->get(route('admin.reports.index'))->assertForbidden();
            $this->actingAs($staff)->get(route('admin.bookings.index'))->assertForbidden();
            $this->actingAs($staff)->get(route('staff.reports'))->assertOk();
        }

        $customer = $booking->user;
        $this->actingAs($customer)->get(route('staff.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('staff.schedule'))->assertForbidden();
    }

    public function test_ticket_scan_results_cover_valid_used_wrong_showtime_type_and_invalid(): void
    {
        // Suất mẫu chiếu ngày mai: tắt cửa sổ giờ soát vé để kiểm tra các trạng thái khác.
        config(['cinema.checkin_open_minutes' => 0]);
        $booking = $this->confirm($this->makeBooking());
        $checker = $this->staff(User::ROLE_TICKET_CHECKER, $booking);
        $ticket = $booking->bookingSeats()->firstOrFail();
        $showtimeId = $booking->showtime_id;
        $otherShowtime = Showtime::create($booking->showtime->only([
            'movie_id', 'room_id', 'format_id', 'price', 'status',
        ]) + ['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(90)]);

        $this->scan($checker, $ticket->ticket_code, 'ticket', $otherShowtime->id)
            ->assertStatus(422)->assertJsonPath('status', 'wrong_showtime');

        $this->scan($checker, route('tickets.verify', $ticket->ticket_code), 'ticket', $showtimeId)
            ->assertOk()->assertJsonPath('status', 'valid');
        $this->scan($checker, $ticket->ticket_code, 'ticket', $showtimeId)
            ->assertStatus(422)->assertJsonPath('status', 'used');
        $this->assertSame(1, BookingSeat::whereKey($ticket->id)->where('ticket_status', 'used')->count());
        $this->assertSame($checker->id, $ticket->fresh()->checked_in_by);

        $this->scan($checker, $ticket->ticket_code, 'concession')
            ->assertStatus(422)->assertJsonPath('status', 'wrong_type');
        $this->scan($checker, 'https://evil.example.com/x', 'ticket', $showtimeId)
            ->assertStatus(422)->assertJsonPath('status', 'invalid');
        $this->scan($checker, 'YF-T-DOESNOTEXIST', 'ticket', $showtimeId)
            ->assertStatus(422)->assertJsonPath('status', 'invalid');
    }

    public function test_ticket_scan_rejects_expired_cancelled_and_unpaid(): void
    {
        $unpaid = $this->makeBooking();
        $checker = $this->staff(User::ROLE_TICKET_CHECKER, $unpaid);
        $this->scan($checker, $unpaid->bookingSeats()->first()->ticket_code, 'ticket', $unpaid->showtime_id)
            ->assertJsonPath('status', 'unpaid');

        $expired = $this->confirm($this->makeBooking());
        $expired->showtime->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
        $checker->cinemas()->attach($expired->showtime->room->cinema_id);
        $this->scan($checker, $expired->bookingSeats()->first()->ticket_code, 'ticket', $expired->showtime_id)
            ->assertJsonPath('status', 'expired');

        $cancelled = $this->makeBooking();
        $checker->cinemas()->attach($cancelled->showtime->room->cinema_id);
        $cancelled->update(['status' => 'cancelled', 'payment_status' => 'cancelled']);
        $this->scan($checker, $cancelled->booking_code, 'ticket', $cancelled->showtime_id)
            ->assertJsonPath('status', 'cancelled');
    }

    public function test_food_qr_is_separate_and_can_only_be_collected_once(): void
    {
        // Suất mẫu chiếu ngày mai: tắt cửa sổ giờ soát vé để kiểm tra các trạng thái khác.
        config(['cinema.checkin_open_minutes' => 0]);
        $booking = $this->confirm($this->makeBooking());
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);
        $order = ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $booking->user_id,
            'cinema_id' => $booking->showtime->room->cinema_id,
            'total_amount' => 50000,
            'status' => 'paid',
            'paid_at' => now(),
            'fulfillment_status' => 'ready',
        ]);

        $this->scan($seller, $order->order_code, 'ticket', $booking->showtime_id)
            ->assertJsonPath('status', 'wrong_type');
        $this->scan($seller, $order->order_code, 'concession')->assertOk()->assertJsonPath('status', 'valid');
        $this->scan($seller, $order->order_code, 'concession')->assertJsonPath('status', 'used');
        $this->assertSame('completed', $order->fresh()->fulfillment_status);
        // Vé phim vẫn dùng độc lập sau khi đã nhận đồ ăn.
        $this->scan($seller, $booking->bookingSeats()->first()->ticket_code, 'ticket', $booking->showtime_id)
            ->assertJsonPath('status', 'valid');
    }

    public function test_seller_shift_report_only_contains_own_sales(): void
    {
        $mine = $this->confirm($this->makeBooking());
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $mine);
        $mine->update(['sold_by' => $seller->id, 'customer_name' => 'Khach cua toi']);
        $others = $this->makeBooking();
        $others->update(['showtime_id' => $mine->showtime_id, 'status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'customer_name' => 'Khach nguoi khac']);

        $this->actingAs($seller)
            ->get(route('staff.reports', ['from' => now()->subHour()->format('Y-m-d\TH:i'), 'to' => now()->addMinute()->format('Y-m-d\TH:i')]))
            ->assertOk()
            ->assertSee($mine->booking_code)
            ->assertDontSee($others->booking_code)
            ->assertSee('Ca sáng');
    }
}
