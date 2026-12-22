<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Room;
use App\Models\Seat;
use App\Models\StaffShift;
use App\Models\User;
use App\Services\Booking\BookingReleaser;
use App\Services\Payment\PaymentService;
use App\Services\TicketTypePricing;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Các lỗi tìm được khi cố tình "phá web" (báo cáo 34 lỗi, 21/12/2026): mỗi kiểm thử giữ một lỗi không quay lại.
 */
class AbuseFixesTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payment.gateways.vietqr.enabled' => true,
            'payment.gateways.vietqr.bank_bin' => '970418',
            'payment.gateways.vietqr.bank_name' => 'BIDV',
            'payment.gateways.vietqr.account_no' => '1234567890',
            'payment.gateways.vietqr.account_name' => 'RAP YUNFLIMS',
        ]);
        Mail::fake();
    }

    private function staffFor(Booking $booking, string $role): User
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_active' => true, 'role' => $role])->save();
        $staff->cinemas()->attach($booking->showtime->room->cinema_id);

        return $staff;
    }

    private function customer(bool $verified = true): User
    {
        $user = $verified ? User::factory()->create() : User::factory()->unverified()->create();
        $user->forceFill(['is_active' => true])->save();

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        return $admin;
    }

    /** Lỗi 1, 2, 14: hủy đơn đang chờ chuyển khoản thì giao dịch chờ bị đóng; tiền về muộn được ghi vào sổ trả lại khách. */
    public function test_cancelled_pending_transfer_cannot_be_confirmed_as_a_sale(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');

        $this->actingAs($booking->user)->post(route('bookings.cancel', $booking))->assertRedirect();
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);

        // Khách vẫn chuyển tiền: nhân viên bấm xác nhận thì đơn không được bán lại mà ghi "cần trả lại khách".
        $staff = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $this->actingAs($staff)->post(route('staff.transfers.confirm', $payment));
        $this->assertNotSame('confirmed', $booking->fresh()->status);
        $this->assertSame(1, PaymentRefund::where('payment_id', $payment->id)->where('status', PaymentRefund::STATUS_REQUESTED)->count());

        // Bấm lại không ghi trùng.
        $this->actingAs($staff)->post(route('staff.transfers.confirm', $payment));
        $this->assertSame(1, PaymentRefund::where('payment_id', $payment->id)->count());
    }

    /** Lỗi 1: hủy đơn đã chuyển khoản thì rạp phải tự trả, nằm trong danh sách "Trả tiền cho khách" tới khi nhân viên bấm "Đã trả". */
    public function test_refund_of_a_bank_transfer_waits_in_the_payout_list(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $staff = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $this->actingAs($staff)->post(route('staff.transfers.confirm', $payment));
        $this->assertSame('paid', $booking->fresh()->payment_status);

        $this->actingAs($this->admin())->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Khách đổi ý'])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Trả tiền cho khách'));

        $refund = PaymentRefund::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(PaymentRefund::STATUS_REQUESTED, $refund->status);
        $this->assertSame(PaymentRefund::METHOD_BANK_TRANSFER, $refund->method);

        $this->actingAs($staff)->get(route('staff.refunds.index'))->assertOk()->assertSee($booking->booking_code);
        $this->actingAs($staff)->post(route('staff.refunds.paid', $refund), ['note' => 'Đã chuyển STK 0123'])->assertSessionHas('success');
        $this->assertSame(PaymentRefund::STATUS_SUCCEEDED, $refund->fresh()->status);
        $this->assertSame(Payment::STATUS_REFUNDED, $payment->fresh()->status);
    }

    /** Lỗi 7: đơn đang chờ chuyển khoản vẫn tính vào giới hạn 3 đơn giữ ghế. */
    public function test_pending_transfer_bookings_count_towards_the_hold_limit(): void
    {
        $first = $this->makeBooking();
        $user = $first->user;
        for ($i = 0; $i < 3; $i++) {
            $booking = $i === 0 ? $first : tap($this->makeBooking(), fn ($b) => $b->update(['user_id' => $user->id]));
            app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
            // Quá 10 phút giữ ghế nhưng vẫn đang chờ đối soát chuyển khoản.
            $booking->update(['hold_expires_at' => now()->subMinutes(5)]);
        }

        $other = $this->makeBooking();
        $seat = Seat::where('room_id', $other->showtime->room_id)->orderByDesc('seat_number')->first();
        $this->actingAs($user)->post(route('bookings.store', $other->showtime), ['seats' => [$seat->id]])
            ->assertSessionHasErrors();
    }

    /** Lỗi 6: không mở ca thì không bán vé tại quầy được. */
    public function test_counter_sale_needs_an_open_shift(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $seat = Seat::where('room_id', $booking->showtime->room_id)->orderByDesc('seat_number')->first();

        $this->actingAs($seller)->post(route('staff.pos.store'), [
            'cinema_id' => $booking->showtime->room->cinema_id,
            'showtime_id' => $booking->showtime_id,
            'seat_ids' => [$seat->id],
            'customer_name' => 'Khách lẻ',
            'customer_phone' => '0912345678',
            'pos_request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('pos');
    }

    /** Lỗi 5: sửa phòng không chuyển được sang rạp khác. */
    public function test_room_cannot_move_to_another_cinema(): void
    {
        $booking = $this->makeBooking();
        $room = $booking->showtime->room;
        $otherCinema = \App\Models\Cinema::create(['name' => 'Rạp khác '.Str::random(5), 'address' => 'x', 'city' => 'Hà Nội', 'is_active' => true]);

        $this->actingAs($this->admin())->put(route('admin.rooms.update', $room), [
            'cinema_id' => $otherCinema->id,
            'room_code' => $room->room_code,
            'name' => $room->name,
            'total_seats' => $room->total_seats,
            'is_active' => 1,
            'format_ids' => $room->formats()->pluck('formats.id')->all(),
        ])->assertSessionHasErrors();

        $this->assertSame($booking->showtime->room->cinema_id, Room::find($room->id)->cinema_id);
    }

    /** Lỗi 12, 32: đơn được giảm hết còn 0 đ thì xác nhận thẳng, không tạo chuyển khoản 0 đ, không cộng điểm. */
    public function test_zero_amount_booking_is_confirmed_without_a_transfer_and_earns_no_points(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['discount_amount' => $booking->total_amount]);

        try {
            app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
            $this->fail('Đơn 0 đ không được tạo giao dịch chuyển khoản.');
        } catch (ValidationException) {
        }

        $this->actingAs($booking->user)->post(route('bookings.payment.process', $booking), ['confirm_free' => 1])
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('success');

        $fresh = $booking->fresh();
        $this->assertSame('confirmed', $fresh->status);
        $this->assertSame('free', $fresh->payment_method);
        $this->assertSame(0, (int) $booking->user->fresh()->loyalty_points);
        $this->assertSame(0, Payment::where('booking_id', $booking->id)->count());
    }

    /** Lỗi 12: nút "đơn 0 đ" không dùng được cho đơn còn tiền phải trả. */
    public function test_free_confirmation_is_refused_when_money_is_due(): void
    {
        $booking = $this->makeBooking();

        $this->actingAs($booking->user)->post(route('bookings.payment.process', $booking), ['confirm_free' => 1])
            ->assertSessionHasErrors('payment');
        $this->assertSame('pending', $booking->fresh()->status);
    }

    /** Lỗi 13: đơn toàn vé trẻ em bị từ chối. */
    public function test_child_tickets_must_come_with_an_adult(): void
    {
        $this->expectException(ValidationException::class);
        TicketTypePricing::assertChildAccompanied(['child', 'child']);
    }

    public function test_child_with_an_adult_is_accepted(): void
    {
        TicketTypePricing::assertChildAccompanied(['child', null]);
        TicketTypePricing::assertChildAccompanied(['adult', 'child']);
        $this->addToAssertionCount(1);
    }

    /** Lỗi 30: ghế rạp vừa khóa (hỏng) thì không trả tiền cho ghế đó được. */
    public function test_locked_seat_blocks_payment(): void
    {
        $booking = $this->makeBooking();
        Seat::whereKey($booking->bookingSeats()->first()->seat_id)->update(['is_active' => false]);

        $this->actingAs($booking->user)->post(route('bookings.payment.process', $booking), ['gateway' => 'vietqr', 'method' => 'vietqr'])
            ->assertSessionHasErrors('payment');
        $this->assertSame(0, Payment::where('booking_id', $booking->id)->count());
    }

    /** Lỗi 32: điểm làm tròn xuống, không có mức tối thiểu 10 điểm mỗi đơn. */
    public function test_points_are_rounded_down_without_a_minimum(): void
    {
        $booking = $this->makeBooking();
        $loyalty = app(\App\Services\LoyaltyService::class);

        $booking->total_amount = 15000;
        $this->assertSame(1, $loyalty->pointsFor($booking));
        $booking->total_amount = 5000;
        $this->assertSame(0, $loyalty->pointsFor($booking));
    }

    /** Lỗi 33: đơn đồ ăn chờ trả tiền quá 24 giờ tự hủy; mỗi khách tối đa 3 đơn chờ. */
    public function test_stale_food_orders_expire_and_pending_orders_are_limited(): void
    {
        $booking = $this->makeBooking();
        $user = $booking->user;
        $cinemaId = $booking->showtime->room->cinema_id;
        $make = fn () => ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $user->id,
            'cinema_id' => $cinemaId,
            'customer_name' => $user->name,
            'total_amount' => 50000,
            'status' => 'pending',
            'fulfillment_status' => 'pending',
        ]);

        $old = $make();
        $old->forceFill(['created_at' => now()->subHours(25)])->save();
        $make();
        $make();

        $product = \App\Models\ConcessionProduct::create(['name' => 'Bắp '.Str::random(5), 'category' => 'food', 'price' => 50000, 'is_active' => true]);
        $this->actingAs($user)->post(route('concession-orders.store'), [
            'cinema_id' => $cinemaId,
            'items' => [$product->id => 1],
        ])->assertSessionHasErrors('items');

        app(BookingReleaser::class)->expireStaleConcessionOrders();
        $this->assertSame('cancelled', $old->fresh()->status);
    }

    /** Lỗi 19: không đổi vai trò hay khóa nhân viên đang mở ca. */
    public function test_staff_with_an_open_shift_cannot_be_demoted_or_locked(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $this->openShift($seller, $booking->showtime->room->cinema_id);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.users.role', $seller), ['role' => User::ROLE_TICKET_CHECKER])
            ->assertSessionHasErrors('role');
        $this->actingAs($admin)->patch(route('admin.users.active', $seller))
            ->assertSessionHasErrors('user');

        $this->assertSame(User::ROLE_TICKET_SELLER, $seller->fresh()->role);
        $this->assertTrue((bool) $seller->fresh()->is_active);
    }

    /** Lỗi 24: đóng ca lệch tiền phải ghi chú; tiền đầu ca tối đa 100 triệu. */
    public function test_shift_rules_for_absurd_cash_values(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $cinemaId = $booking->showtime->room->cinema_id;

        $this->actingAs($seller)->post(route('staff.shifts.store'), ['cinema_id' => $cinemaId, 'opening_cash' => 1000000000])
            ->assertSessionHasErrors('opening_cash');

        $shift = $this->openShift($seller, $cinemaId);
        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 999000])
            ->assertSessionHasErrors('note');
        $this->assertNull($shift->fresh()->closed_at);
    }

    /** Lỗi 11, 29: mật khẩu phải có chữ và số, khác mật khẩu cũ. */
    public function test_passwords_need_letters_and_numbers(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Khách', 'email' => 'weak-'.Str::random(6).'@example.test',
            'password' => '12345678', 'password_confirmation' => '12345678',
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->admin())->post(route('admin.users.store'), [
            'name' => 'NV', 'email' => 'nv-'.Str::random(6).'@example.test',
            'password' => '12345678', 'password_confirmation' => '12345678',
            'role' => User::ROLE_CONTENT_STAFF,
        ])->assertSessionHasErrors('password');

        $user = $this->customer();
        $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
    }

    /** Lỗi 11: đổi mật khẩu thành công, đăng nhập lại bằng mật khẩu mới được. */
    public function test_customer_can_change_password(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'password', 'password' => 'matkhau456', 'password_confirmation' => 'matkhau456',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('matkhau456', $user->fresh()->password));
    }

    /** Lỗi 24, 28: số điện thoại toàn ký tự đặc biệt bị từ chối. */
    public function test_phone_made_of_symbols_is_rejected(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Khách', 'email' => 'phone-'.Str::random(6).'@example.test', 'phone' => '( ) . - +',
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ])->assertSessionHasErrors('phone');
    }

    /** Lỗi 24: đổi email phải nhập mật khẩu hiện tại. */
    public function test_changing_email_needs_the_current_password(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->put(route('profile.update'), ['name' => $user->name, 'email' => 'new-'.Str::random(6).'@example.test'])
            ->assertSessionHasErrors('current_password_for_email');
    }

    /** Lỗi 34: khách mới đăng ký phải xác minh email trước khi chọn ghế. */
    public function test_new_customer_must_verify_email_before_booking(): void
    {
        Notification::fake();
        $email = 'verify-'.Str::random(6).'@example.test';
        $this->post(route('register.store'), [
            'name' => 'Khách mới', 'email' => $email,
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', $email)->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);

        $booking = $this->makeBooking();
        $this->actingAs($user)->get(route('bookings.seats', $booking->showtime))
            ->assertRedirect(route('verification.notice'));

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->actingAs($user->fresh())->get(route('bookings.seats', $booking->showtime))->assertOk();
    }

    /** Lỗi 34: liên kết sai chữ ký không xác minh được. */
    public function test_tampered_verification_link_is_rejected(): void
    {
        $user = $this->customer(false);
        $this->actingAs($user)->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))
            ->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /** Lỗi 31: xuất báo cáo với "từ ngày" sau "đến ngày" bị từ chối. */
    public function test_report_export_rejects_reversed_dates(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.reports.export', ['from' => now()->addYear()->toDateString()]))
            ->assertSessionHasErrors('from');
    }

    /** Lỗi 8: quét mã đơn ở cửa phòng chiếu không cho vào. */
    public function test_booking_code_at_the_door_does_not_check_in(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid']);
        $checker = $this->staffFor($booking, User::ROLE_TICKET_CHECKER);

        $this->actingAs($checker)->post(route('tickets.checkin', $booking->booking_code))
            ->assertSessionHasErrors();
        $this->assertSame(0, (int) $booking->fresh()->checkin_count);
    }
}
