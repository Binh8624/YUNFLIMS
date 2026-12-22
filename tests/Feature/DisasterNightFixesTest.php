<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\EmailLog;
use App\Models\PaymentRefund;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\StaffShift;
use App\Models\User;
use App\Services\Mail\ConfirmationMailer;
use App\Services\Payment\ManualRefunds;
use App\Services\ShowtimeAvailabilityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Các lỗi tìm được khi thử kịch bản "đêm công chiếu" (vòng 6, 22/12/2026).
 */
class DisasterNightFixesTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::forget(ConfirmationMailer::PAUSE_CACHE_KEY);
        parent::tearDown();
    }

    private function user(string $role = User::ROLE_CUSTOMER, ?int $cinemaId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'role' => $role])->save();
        if ($cinemaId) {
            $user->cinemas()->attach($cinemaId);
        }

        return $user;
    }

    private function seatId(Booking $booking, string $code): int
    {
        return (int) Seat::where('room_id', $booking->showtime->room_id)->where('seat_code', $code)->value('id');
    }

    /** Lỗi 1: một ghế lẻ có sẵn ở góc phòng không được chặn mọi đơn khác; bị cảnh báo thì không giữ ghế. */
    public function test_an_old_lone_seat_elsewhere_does_not_block_other_customers(): void
    {
        $booking = $this->makeBooking(); // giữ A1, A2
        foreach (range(1, 4) as $number) {
            Seat::create([
                'room_id' => $booking->showtime->room_id, 'seat_code' => 'B'.$number, 'row_number' => 2,
                'seat_number' => $number, 'seat_type' => 'standard', 'is_active' => true,
            ]);
        }
        // Đơn giữ A1 và A3: A2 và A4 thành ghế lẻ từ trước.
        BookingSeat::where('booking_id', $booking->id)->where('seat_id', $this->seatId($booking, 'A2'))
            ->update(['seat_id' => $this->seatId($booking, 'A3')]);

        $other = $this->user();
        $this->actingAs($other)->postJson(route('bookings.seats.check', $booking->showtime), [
            'seats' => [$this->seatId($booking, 'B1'), $this->seatId($booking, 'B2')],
        ])->assertOk()->assertJsonPath('valid', true)->assertJsonPath('singleSeatMessage', null)
            ->assertJsonPath('isolatedSeatIds', []);
        $this->assertSame(2, BookingSeat::whereHas('booking', fn ($query) => $query->where('user_id', $other->id))->count());

        // Cách chọn tạo ghế lẻ MỚI (B4) bị cảnh báo, nêu đúng tên ghế, và không giữ thêm ghế B3.
        $this->actingAs($other)->postJson(route('bookings.seats.check', $booking->showtime), [
            'seats' => [$this->seatId($booking, 'B1'), $this->seatId($booking, 'B2'), $this->seatId($booking, 'B3')],
        ])->assertOk()->assertJsonPath('isolatedSeatIds', [$this->seatId($booking, 'B4')])
            ->assertJson(fn ($json) => $json->where('singleSeatMessage', fn ($message) => str_contains($message, 'B4'))->etc());
        $this->assertFalse(BookingSeat::where('seat_id', $this->seatId($booking, 'B3'))->whereNull('released_at')->exists());
    }

    /** Lỗi 2: hộp thư hỏng chỉ làm chậm một lần, các email sau tạm ngừng gửi (vẫn giữ để gửi lại). */
    public function test_a_broken_mail_server_pauses_sending_instead_of_hanging_every_request(): void
    {
        config(['queue.default' => 'database', 'mail.send_now' => true]);
        $this->assertSame(8, config('mail.mailers.smtp.timeout'));
        $first = $this->makeBooking();
        $second = $this->makeBooking();
        foreach ([$first, $second] as $booking) {
            $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now()]);
        }

        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Hộp thư không trả lời'));
        $firstLog = app(ConfirmationMailer::class)->queueBookingConfirmation($first->fresh());
        $secondLog = app(ConfirmationMailer::class)->queueBookingConfirmation($second->fresh());

        $this->assertSame(1, $firstLog->fresh()->attempts);
        $this->assertSame(0, $secondLog->fresh()->attempts, 'Email thứ hai không được thử khi hộp thư vừa lỗi.');
        $this->assertSame(EmailLog::STATUS_QUEUED, $secondLog->fresh()->status);
        $this->assertTrue(ConfirmationMailer::mailIsPaused());
    }

    /** Lỗi 3: thu ngân bỏ về quên đóng ca thì quản lý rạp đóng hộ (bắt buộc ghi lý do), và được báo ca mở quá lâu. */
    public function test_manager_can_close_a_forgotten_shift_with_a_reason(): void
    {
        $booking = $this->makeBooking();
        $cinemaId = $booking->showtime->room->cinema_id;
        $seller = $this->user(User::ROLE_TICKET_SELLER, $cinemaId);
        $manager = $this->user(User::ROLE_BRANCH_MANAGER, $cinemaId);
        $otherSeller = $this->user(User::ROLE_TICKET_SELLER, $cinemaId);
        $outsider = $this->user(User::ROLE_BRANCH_MANAGER, $this->makeBooking()->showtime->room->cinema_id);
        $shift = $this->openShift($seller, $cinemaId);
        $shift->update(['opened_at' => now()->subHours(StaffShift::STALE_AFTER_HOURS + 1)]);

        $this->actingAs($manager)->get(route('staff.shifts.index'))
            ->assertOk()->assertSee('ca mở quá')->assertSee($seller->name);
        $this->actingAs($manager)->get(route('staff.shifts.show', $shift))->assertOk()->assertSee('Đóng ca hộ');

        $this->actingAs($otherSeller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0, 'note' => 'Đóng giúp'])->assertForbidden();
        $this->actingAs($outsider)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0, 'note' => 'Đóng giúp'])->assertForbidden();
        $this->actingAs($manager)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0])->assertSessionHasErrors('note');
        $this->assertNull($shift->fresh()->closed_at);

        $this->actingAs($manager)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0, 'note' => 'Thu ngân đã về'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($shift->fresh()->closed_at);
        $this->assertStringStartsWith('Đóng hộ bởi '.$manager->name, $shift->fresh()->note);
    }

    private function startedPaidBooking(): Booking
    {
        $booking = $this->makeBooking();
        $booking->showtime->update(['starts_at' => now()->subMinutes(20), 'ends_at' => now()->addMinutes(70)]);
        $booking->update([
            'status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'cash_counter',
            'paid_at' => now()->subHour(), 'hold_expires_at' => null, 'checkin_count' => 1, 'ticket_used_at' => now()->subMinutes(25),
        ]);

        return $booking->fresh();
    }

    /** Lỗi 4: suất đang chiếu gặp sự cố vẫn hoàn tiền được, kể cả vé đã soát; chữ báo lỗi là tiếng Việt. */
    public function test_incident_refund_for_a_started_showtime_with_scanned_tickets(): void
    {
        $booking = $this->startedPaidBooking();
        $admin = $this->user(User::ROLE_SUPER_ADMIN);

        $this->actingAs($admin)->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Khách phàn nàn'])
            ->assertSessionHasErrors(['booking' => 'Khách đã soát vé vào phòng nên không hủy được theo cách thông thường. Nếu suất chiếu gặp sự cố, hãy dùng "Hủy suất vì sự cố" để hoàn tiền.']);
        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertSee('Suất chiếu gặp sự cố');

        $this->actingAs($admin)->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Máy chiếu hỏng giữa suất', 'incident' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertSame(PaymentRefund::STATUS_REQUESTED, PaymentRefund::where('booking_id', $booking->id)->value('status'));
    }

    public function test_whole_started_showtime_can_be_cancelled_for_an_incident(): void
    {
        $booking = $this->startedPaidBooking();
        $showtime = $booking->showtime;
        $admin = $this->user(User::ROLE_SUPER_ADMIN);

        $this->actingAs($admin)->delete(route('admin.showtimes.destroy', $showtime))
            ->assertRedirect(route('admin.rooms.cancel-showtimes', ['room' => $showtime->room_id, 'showtime' => $showtime->id]));
        $this->actingAs($admin)->get(route('admin.rooms.cancel-showtimes', ['room' => $showtime->room_id, 'showtime' => $showtime->id]))
            ->assertOk()->assertSee('Hủy suất đang chiếu vì sự cố')->assertSee('Hủy suất này và hoàn tiền');

        $this->actingAs($admin)->post(route('admin.rooms.cancel-showtimes.store', $showtime->room_id), [
            'from' => $showtime->starts_at->toDateString(),
            'to' => $showtime->starts_at->toDateString(),
            'showtime' => $showtime->id,
            'expected_count' => 1,
            'reason' => 'Máy chiếu hỏng lúc 23:20',
            'confirm_text' => 'HỦY',
        ])->assertSessionHasNoErrors()->assertSessionHas('cancellation_result', fn ($result) => $result['failures'] === []);

        $this->assertSame('cancelled', $showtime->fresh()->status);
        $this->assertSame('refunded', $booking->fresh()->payment_status);
    }

    /** Lỗi 5: đường dẫn hủy một suất đã chiếu xong lâu không còn rơi về form hủy cả phòng. */
    public function test_cancel_link_for_an_old_showtime_does_not_offer_to_cancel_the_whole_room(): void
    {
        $booking = $this->makeBooking();
        $old = $booking->showtime;
        $old->update(['starts_at' => now()->subDays(6), 'ends_at' => now()->subDays(6)->addMinutes(90)]);
        Showtime::create([
            'movie_id' => $old->movie_id, 'room_id' => $old->room_id, 'format_id' => $old->format_id,
            'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(90), 'price' => 80000, 'status' => 'scheduled',
        ]);
        $admin = $this->user(User::ROLE_SUPER_ADMIN);

        $this->actingAs($admin)->get(route('admin.rooms.cancel-showtimes', ['room' => $old->room_id, 'showtime' => $old->id]))
            ->assertOk()
            ->assertSee('không hủy được nữa')
            ->assertDontSee('name="confirm_text"', false)
            ->assertDontSee('suất chiếu</button>', false);
    }

    /** Lỗi 6: email và lịch hướng dẫn ra quầy in vé giấy, không bảo đưa QR ở cửa. */
    public function test_calendar_invite_points_to_the_counter_not_the_door(): void
    {
        $booking = $this->makeBooking();
        $text = app(\App\Services\Ticket\CalendarInvite::class)->description($booking->load('bookingSeats.seat'));

        $this->assertStringContainsString('quầy vé', $text);
        $this->assertStringNotContainsString('tại cửa soát vé', $text);
    }

    /** Lỗi 7 và 8: sau nửa đêm trang hôm nay vẫn thấy suất đang chiếu; trang soát vé ghi ngày của suất. */
    public function test_after_midnight_the_running_premiere_is_still_visible(): void
    {
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        Carbon::setTestNow(Carbon::parse('2027-01-10 00:30', config('app.timezone')));
        $showtime->update([
            'starts_at' => Carbon::parse('2027-01-09 23:00', config('app.timezone')),
            'ends_at' => Carbon::parse('2027-01-10 02:01', config('app.timezone')),
        ]);
        $checker = $this->user(User::ROLE_TICKET_CHECKER, $showtime->room->cinema_id);
        $manager = $this->user(User::ROLE_BRANCH_MANAGER, $showtime->room->cinema_id);

        $this->actingAs($manager)->get(route('staff.dashboard'))->assertOk()
            ->assertSee($showtime->movie->title)->assertSee('từ ngày 09/01');
        $this->actingAs($checker)->get(route('staff.scanner'))->assertOk()->assertSee('23:00 ngày 09/01');
    }

    /** Lỗi 9: tiền chuyển khoản đến sau khi đơn đã hủy không còn hiện "Chưa thanh toán". */
    public function test_booking_page_explains_money_that_arrived_after_cancellation(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'cancelled', 'payment_status' => 'cancelled', 'cancelled_at' => now()]);
        app(ManualRefunds::class)->requestPayout(['booking_id' => $booking->id], 160000, PaymentRefund::METHOD_BANK_TRANSFER, null, $booking->user, 'Tiền đến sau');

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Tiền đến sau khi đơn đã hủy, rạp đang trả lại');
    }

    /** Lỗi 10, 12, 13: wifi chung, chữ "367 ngày", suất 23:30. */
    public function test_small_limits_are_sensible(): void
    {
        $this->assertGreaterThanOrEqual(100, config('auth.login_attempts_per_ip_per_minute'));

        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin)->get(route('admin.reports.index', ['from' => '2024-01-01', 'to' => '2026-01-01']))
            ->assertSessionHasErrors(['to' => 'Khoảng thời gian báo cáo tối đa 1 năm. Hãy chọn "Đến ngày" sớm hơn.']);

        $booking = $this->makeBooking();
        $slots = app(ShowtimeAvailabilityService::class)->availableSlots(
            $booking->showtime->movie, $booking->showtime->room, now()->addDays(3)->toDateString()
        );
        $this->assertContains('23:30', $slots->pluck('time')->all());
    }
}
