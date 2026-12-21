<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\Review;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * QA vòng 4: các lỗi tìm được khi kiểm thử lại toàn bộ luồng đặt vé, thanh toán, hoàn tiền.
 */
class QaRound4RegressionTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** @return array<int, int> 4 ghế của phòng, theo thứ tự; đơn mẫu giữ 2 ghế đầu. */
    private function seatIds(Booking $booking): array
    {
        return Seat::where('room_id', $booking->showtime->room_id)->orderBy('seat_number')->pluck('id')->all();
    }

    private function customer(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'loyalty_points' => 0])->save();

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        return $admin;
    }

    private function mockSuccess(Payment $payment): void
    {
        $payload = [
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'MOCK-'.Str::random(8),
            'amount' => (string) $payment->amount,
            'status' => 'success',
            'nonce' => Str::random(8),
        ];
        $payload['signature'] = (new MockGateway)->sign($payload);
        $this->postJson(route('payment.webhook', ['gateway' => 'mock']), $payload)->assertOk();
    }

    public function test_seats_cannot_change_while_a_gateway_payment_is_pending(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');

        $this->actingAs($booking->user)
            ->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => $this->seatIds($booking)])
            ->assertOk()
            ->assertJson(['valid' => false]);

        $this->mockSuccess($payment);
        $booking->refresh();
        $this->assertTrue($booking->isPaid());
        $this->assertSame(2, $booking->bookingSeats()->whereNull('released_at')->count());
        $this->assertSame('160000.00', $booking->total_amount);
    }

    public function test_voucher_is_recalculated_when_the_customer_removes_seats(): void
    {
        $booking = $this->makeBooking();
        $promotion = Promotion::create([
            'name' => 'Giảm 150k cho đơn từ 160k',
            'code' => 'QA4'.Str::upper(Str::random(6)),
            'discount_type' => Promotion::TYPE_FIXED,
            'discount_value' => 150000,
            'min_order_amount' => 160000,
            'usage_count' => 0,
            'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_ALL,
            'is_active' => true,
        ]);
        $this->actingAs($booking->user)
            ->post(route('bookings.promotion.store', $booking), ['promotion_code' => $promotion->code]);
        $this->assertSame('150000.00', $booking->fresh()->discount_amount);

        $this->actingAs($booking->user)
            ->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$this->seatIds($booking)[0]]])
            ->assertOk()
            ->assertJson(['valid' => true])
            ->assertJsonPath('promotionNotice', fn ($notice) => str_contains((string) $notice, $promotion->code));

        $booking->refresh();
        $this->assertSame('80000.00', $booking->total_amount);
        $this->assertSame('0.00', $booking->discount_amount);
        $this->assertNull($booking->promotion_id);
        $this->assertSame(0, $promotion->fresh()->usage_count);
        $this->assertSame(80000.0, app(PaymentService::class)->payableAmount($booking));
    }

    public function test_seat_check_respects_the_active_hold_limit(): void
    {
        $template = $this->makeBooking();
        $user = $this->customer();
        $seatId = $this->seatIds($template)[3];

        for ($day = 0; $day < Booking::MAX_ACTIVE_HOLDS_PER_USER + 2; $day++) {
            $showtime = Showtime::create(array_merge(
                $template->showtime->only(['movie_id', 'room_id', 'format_id', 'price', 'status']),
                ['starts_at' => now()->addDays(3 + $day), 'ends_at' => now()->addDays(3 + $day)->addMinutes(90)]
            ));
            $this->actingAs($user)->postJson(route('bookings.seats.check', $showtime), ['seats' => [$seatId]]);
        }

        $this->assertSame(Booking::MAX_ACTIVE_HOLDS_PER_USER, Booking::where('user_id', $user->id)->activeHolds()->count());
    }

    public function test_deselecting_every_seat_releases_the_hold(): void
    {
        $booking = $this->makeBooking();

        $this->actingAs($booking->user)
            ->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => []])
            ->assertOk()
            ->assertJson(['valid' => true, 'hold' => null]);

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame(0, $booking->bookingSeats()->whereNull('released_at')->count());
    }

    public function test_expired_hold_with_pending_gateway_payment_still_blocks_its_seats(): void
    {
        $booking = $this->makeBooking();
        app(PaymentService::class)->initiate($booking, 'mock', 'mock');
        $booking->update(['hold_expires_at' => now()->subMinute()]);
        [$first, $second] = $this->seatIds($booking);
        $other = $this->customer();

        $this->actingAs($other)
            ->getJson(route('bookings.seats.status', $booking->showtime))
            ->assertOk()
            ->assertJsonPath("seatStatuses.{$first}", 'held');

        // Trước đây: HTTP 500 (trùng khóa booking_seats_active_unique).
        $this->actingAs($other)
            ->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$first]])
            ->assertOk()
            ->assertJson(['valid' => false]);

        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill(['is_active' => true])->save();
        $seller->cinemas()->sync([$booking->showtime->room->cinema_id]);
        $this->openShift($seller, (int) $booking->showtime->room->cinema_id);
        $this->actingAs($seller)
            ->post(route('staff.pos.store'), [
                'cinema_id' => $booking->showtime->room->cinema_id,
                'showtime_id' => $booking->showtime_id,
                'seat_ids' => [$first, $second],
                'customer_name' => 'Khách quầy',
                'customer_phone' => '0901234567',
                'pos_request_key' => (string) Str::uuid(),
            ])
            ->assertSessionHasErrors('seat_ids');
    }

    public function test_abandoned_gateway_payment_is_expired_and_seats_returned_without_scheduler(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');
        $booking->update(['hold_expires_at' => now()->subMinutes(40)]);
        Payment::whereKey($payment->id)->update(['created_at' => now()->subMinutes(45)]);

        $this->actingAs($this->customer())
            ->getJson(route('bookings.seats.status', $booking->showtime))
            ->assertOk()
            ->assertJsonPath('seatStatuses.'.$this->seatIds($booking)[0], 'available');

        $this->assertSame(Payment::STATUS_TIMEOUT, $payment->fresh()->status);
        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_admin_can_cancel_and_refund_a_cash_counter_sale(): void
    {
        $template = $this->makeBooking();
        $booking = Booking::create([
            'sold_by' => $this->admin()->id,
            'showtime_id' => $template->showtime_id,
            'booking_code' => Booking::generateBookingCode(),
            'customer_name' => 'Khách quầy',
            'customer_phone' => '0901234567',
            'total_amount' => 80000,
            'status' => 'confirmed',
            'payment_method' => 'cash_counter',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'qr_code' => 'qr',
            'ticket_status' => 'available',
        ]);
        BookingSeat::create([
            'booking_id' => $booking->id,
            'showtime_id' => $template->showtime_id,
            'seat_id' => $this->seatIds($template)[3],
            'price' => 80000,
        ]);

        $this->actingAs($this->admin())
            ->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Bán nhầm ghế'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.bookings.show', $booking));

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('refunded', $booking->payment_status);
        $this->assertSame(0, $booking->bookingSeats()->whereNull('released_at')->count());
    }

    public function test_customer_cannot_self_refund_after_spending_the_points_of_that_booking(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');
        $this->mockSuccess($payment);
        $user = $booking->user->fresh();
        $this->assertGreaterThan(0, $user->loyalty_points);
        $user->forceFill(['loyalty_points' => 0])->save(); // điểm đã đổi lấy voucher

        $this->actingAs($user)
            ->post(route('bookings.cancel', $booking))
            ->assertSessionHasErrors('booking');
        $this->assertTrue($booking->fresh()->isPaid());

        $this->actingAs($this->admin())
            ->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Khách liên hệ quầy'])
            ->assertSessionHasNoErrors();
        $this->assertSame('refunded', $booking->fresh()->payment_status);
    }

    public function test_cancelling_a_showtime_releases_seats_and_vouchers_of_pending_orders(): void
    {
        $booking = $this->makeBooking();
        $promotion = Promotion::create([
            'name' => 'Voucher', 'code' => 'QA4'.Str::upper(Str::random(6)),
            'discount_type' => Promotion::TYPE_PERCENTAGE, 'discount_value' => 10, 'min_order_amount' => 0,
            'usage_count' => 0, 'applies_to' => 'all', 'channel' => Promotion::CHANNEL_ALL, 'is_active' => true,
        ]);
        $this->actingAs($booking->user)
            ->post(route('bookings.promotion.store', $booking), ['promotion_code' => $promotion->code]);
        $this->assertSame(1, $promotion->fresh()->usage_count);

        $this->actingAs($this->admin())
            ->delete(route('admin.showtimes.destroy', $booking->showtime))
            ->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('cancelled', $booking->showtime->fresh()->status);
        $this->assertSame(0, $booking->bookingSeats()->whereNull('released_at')->count());
        $this->assertSame(0, $promotion->fresh()->usage_count);
        $this->assertSame(0, PromotionUsage::where('promotion_id', $promotion->id)->count());
    }

    public function test_partially_checked_in_customer_can_review_the_movie(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'ticket_status' => 'partial']);

        $this->actingAs($booking->user)
            ->post(route('movies.reviews.store', $booking->showtime->movie), ['rating' => 5, 'comment' => 'Hay'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Review::where('user_id', $booking->user_id)->where('movie_id', $booking->showtime->movie_id)->exists());
    }

    public function test_customer_can_reset_a_forgotten_password_by_email(): void
    {
        Notification::fake();
        $user = $this->customer();

        $this->get(route('login'))->assertSee(route('password.request'), false);
        $this->get(route('password.request'))->assertOk()->assertSee('Quên mật khẩu');

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('success');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token, $user) {
            $token = $notification->token;
            $mail = $notification->toMail($user);

            return $mail->subject === 'YUNFLIMS - Đặt lại mật khẩu' && str_contains($mail->actionUrl, '/reset-password/');
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();
        $this->post(route('password.update'), [
            'token' => 'sai-token', 'email' => $user->email,
            'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123',
        ])->assertSessionHasErrors('email');

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('MatKhauMoi123', $user->fresh()->password));
    }

    public function test_forgot_password_does_not_reveal_accounts_or_unlock_locked_users(): void
    {
        Notification::fake();
        $locked = $this->customer();
        $locked->forceFill(['is_active' => false])->save();

        $unknown = $this->post(route('password.email'), ['email' => 'khong-ton-tai@example.com']);
        $known = $this->post(route('password.email'), ['email' => $locked->email]);

        $this->assertSame($unknown->getSession()->get('success'), $known->getSession()->get('success'));
        Notification::assertNothingSent();
    }

    public function test_customer_self_refund_stops_at_the_cutoff_but_admin_can_still_refund(): void
    {
        config(['payment.refund_cutoff_hours' => 2]);
        $booking = $this->makeBooking();
        $booking->showtime->update(['starts_at' => now()->addMinutes(90), 'ends_at' => now()->addMinutes(180)]);
        $this->mockSuccess(app(PaymentService::class)->initiate($booking, 'mock', 'mock'));

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertOk()->assertSee('Đã quá hạn tự hủy vé online')->assertDontSee('Hủy vé &amp; hoàn tiền', false);
        $this->actingAs($booking->user)->post(route('bookings.cancel', $booking))->assertSessionHasErrors('booking');
        $this->assertTrue($booking->fresh()->isPaid());

        $this->actingAs($this->admin())
            ->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Máy chiếu hỏng'])
            ->assertSessionHasNoErrors();
        $this->assertSame('refunded', $booking->fresh()->payment_status);
    }

    public function test_tickets_can_only_be_checked_in_once_the_checkin_window_opens(): void
    {
        config(['cinema.checkin_open_minutes' => 60]);
        $booking = $this->makeBooking(); // suất chiếu ngày mai
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'tickets_printed_at' => now()]);
        $checker = User::factory()->create(['role' => User::ROLE_TICKET_CHECKER]);
        $checker->forceFill(['is_active' => true])->save();
        $checker->cinemas()->sync([$booking->showtime->room->cinema_id]);
        $ticketCode = $booking->bookingSeats()->orderBy('id')->value('ticket_code');
        $scan = fn () => $this->actingAs($checker)->postJson(route('staff.scanner.scan'), [
            'code' => $ticketCode, 'scan_type' => 'ticket', 'showtime_id' => $booking->showtime_id,
        ]);

        $scan()->assertStatus(422)->assertJson(['status' => 'too_early']);
        $this->assertSame(0, $booking->bookingSeats()->where('ticket_status', 'used')->count());

        $booking->showtime->update(['starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(120)]);
        $scan()->assertOk()->assertJson(['status' => 'valid']);
    }

    public function test_refund_returns_the_voucher_usage_but_keeps_the_discount_on_record(): void
    {
        $booking = $this->makeBooking();
        $promotion = Promotion::create([
            'name' => 'Voucher 1 lượt', 'code' => 'QA4'.Str::upper(Str::random(6)),
            'discount_type' => Promotion::TYPE_FIXED, 'discount_value' => 20000, 'min_order_amount' => 0,
            'usage_limit' => 1, 'usage_count' => 0, 'applies_to' => 'all', 'channel' => Promotion::CHANNEL_ALL, 'is_active' => true,
        ]);
        $this->actingAs($booking->user)->post(route('bookings.promotion.store', $booking), ['promotion_code' => $promotion->code]);
        $this->mockSuccess(app(PaymentService::class)->initiate($booking->fresh(), 'mock', 'mock'));
        $this->assertSame(1, $promotion->fresh()->usage_count);

        $this->actingAs($booking->user)->post(route('bookings.cancel', $booking))->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame('refunded', $booking->payment_status);
        $this->assertSame('20000.00', $booking->discount_amount);
        $this->assertSame($promotion->id, $booking->promotion_id);
        $this->assertSame(0, $promotion->fresh()->usage_count);
    }
}
