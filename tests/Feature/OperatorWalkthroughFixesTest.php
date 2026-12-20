<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\StaffShift;
use App\Models\User;
use App\Services\Booking\BookingCancellationService;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Các lỗi tìm thấy khi đóng vai người vận hành rạp (20/12/2026).
 */
class OperatorWalkthroughFixesTest extends TestCase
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

    public function test_bank_transfer_refund_waits_until_staff_marks_the_money_sent_back(): void
    {
        [$booking, $staff] = $this->paidByTransfer();

        $this->assertSame(
            BookingCancellationService::OUTCOME_AWAITING_TRANSFER,
            app(BookingCancellationService::class)->cancel($booking->fresh(), $staff, 'Khách xin hủy tại quầy')
        );
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $refund = PaymentRefund::where('booking_id', $booking->id)->sole();
        $this->assertSame(PaymentRefund::STATUS_AWAITING_TRANSFER, $refund->status);
        $this->assertNull($refund->processed_at);

        // Quầy thấy khoản cần chuyển trả, khách thấy rạp đang chuyển trả.
        $this->actingAs($staff)->get(route('staff.transfers.index'))
            ->assertOk()->assertSee('Cần chuyển trả cho khách')->assertSee($booking->booking_code);
        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertOk()->assertSee('Rạp đang chuyển trả');

        // Không ghi chú thì không xác nhận được.
        $this->actingAs($staff)->post(route('staff.transfers.refunded', $refund), ['note' => ''])
            ->assertSessionHasErrors('note');

        $this->actingAs($staff)
            ->post(route('staff.transfers.refunded', $refund), ['note' => 'Đã chuyển vào STK 0123 Vietcombank'])
            ->assertRedirect(route('staff.transfers.index'));
        $refund->refresh();
        $this->assertSame(PaymentRefund::STATUS_SUCCEEDED, $refund->status);
        $this->assertNotNull($refund->processed_at);
        $this->assertSame('Đã chuyển vào STK 0123 Vietcombank', $refund->gateway_response['transfer_note']);

        // Bấm lần hai không ghi nhận thêm.
        $this->actingAs($staff)
            ->post(route('staff.transfers.refunded', $refund), ['note' => 'lần hai'])
            ->assertSessionHasErrors('refund');
    }

    public function test_room_cancellation_reports_bank_transfers_separately(): void
    {
        [$booking, $staff] = $this->paidByTransfer();
        $admin = $this->admin();
        $room = $booking->showtime->room;
        $date = $booking->showtime->starts_at->toDateString();

        $this->actingAs($admin)
            ->post(route('admin.rooms.cancel-showtimes.store', $room), [
                'from' => $date, 'to' => $date, 'reason' => 'Mất điện', 'confirm_text' => 'HỦY', 'expected_count' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('admin.rooms.cancel-showtimes', $room))
            ->assertSee('rạp cần tự chuyển trả tiền');
        $this->assertSame(PaymentRefund::STATUS_AWAITING_TRANSFER, PaymentRefund::where('booking_id', $booking->id)->value('status'));
    }

    public function test_late_bank_transfer_lands_in_the_refund_list(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $payment->update(['status' => Payment::STATUS_TIMEOUT]);
        $staff = $this->staffFor($booking, User::ROLE_TICKET_SELLER);

        app(PaymentService::class)->confirmBankTransfer($payment->fresh(), $staff);

        $refund = PaymentRefund::where('payment_id', $payment->id)->sole();
        $this->assertSame(PaymentRefund::STATUS_AWAITING_TRANSFER, $refund->status);
        $this->actingAs($staff)->get(route('staff.transfers.index'))->assertSee($booking->booking_code);
    }

    public function test_bank_transfer_ticket_hides_the_self_refund_button(): void
    {
        [$booking] = $this->paidByTransfer();

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertDontSee('Hủy vé &amp; hoàn tiền', false)
            ->assertSee('không tự hủy online được');
    }

    public function test_my_tickets_and_booking_lists_show_what_the_customer_paid(): void
    {
        $booking = $this->makeBooking();
        $booking->forceFill(['status' => 'confirmed', 'payment_status' => 'paid', 'discount_amount' => 30000])->save();
        ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $booking->user_id,
            'booking_id' => $booking->id,
            'cinema_id' => $booking->showtime->room->cinema_id,
            'customer_name' => 'Khách',
            'total_amount' => 110000,
            'status' => 'paid',
            'fulfillment_status' => 'pending',
        ]);

        // 160.000 vé + 110.000 đồ ăn − 30.000 giảm giá.
        $this->actingAs($booking->user)->get(route('bookings.history'))->assertOk()->assertSee('240.000 đ');
        $this->actingAs($this->admin())->get(route('admin.bookings.index', ['search' => $booking->booking_code]))
            ->assertOk()->assertSee('240.000 đ');
    }

    public function test_auto_schedule_uses_extra_movie_formats_and_rounds_start_times(): void
    {
        $admin = $this->admin();
        Room::where('is_active', true)->update(['is_active' => false]);
        $twoD = Format::where('slug', '2d')->firstOrFail();
        $threeD = Format::where('slug', '3d')->firstOrFail();
        $cinema = Cinema::create(['name' => 'Rạp '.Str::random(6), 'address' => 'x', 'city' => 'Hà Nội', 'is_active' => true]);
        $room = Room::create([
            'cinema_id' => $cinema->id, 'room_code' => 'T'.Str::upper(Str::random(8)), 'name' => 'Phòng 3D',
            'format_id' => $threeD->id, 'total_seats' => 60, 'is_active' => true,
        ]);
        $movie = Movie::create([
            'title' => 'Phim '.Str::random(6), 'genre' => 'Drama', 'duration' => 148,
            'status' => 'now_showing', 'age_rating' => 'P', 'format_id' => $twoD->id,
        ]);
        $movie->formats()->attach([$twoD->id, $threeD->id]);
        $day = Carbon::tomorrow()->toDateString();

        $data = [
            'movie_id' => $movie->id, 'format_id' => $threeD->id, 'starts_on' => $day,
            'daily_fill' => 1, 'daily_start_time' => '09:00', 'break_minutes' => 30, 'room_ids' => [$room->id],
        ];
        $this->actingAs($admin)->post(route('admin.showtimes.auto.store'), $data)->assertSessionHasNoErrors();

        $starts = Showtime::where('room_id', $room->id)->orderBy('starts_at')->get()
            ->map(fn (Showtime $showtime) => $showtime->starts_at->format('H:i'))->all();
        // 09:00 + 148 phút + 30 phút nghỉ = 11:58 -> làm tròn 12:00.
        $this->assertSame(['09:00', '12:00', '15:00', '18:00'], $starts);
        $this->assertTrue(Showtime::where('room_id', $room->id)->where('format_id', $threeD->id)->exists());
    }

    public function test_closing_a_shift_with_a_cash_difference_needs_a_note(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $this->actingAs($seller)->post(route('staff.shifts.store'), [
            'cinema_id' => $booking->showtime->room->cinema_id, 'opening_cash' => 500000,
        ]);
        $shift = StaffShift::where('user_id', $seller->id)->sole();

        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 480000])
            ->assertSessionHasErrors('note');
        $this->assertTrue($shift->fresh()->isOpen());

        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 480000, 'note' => 'Thối nhầm cho khách'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($shift->fresh()->isOpen());
    }

    public function test_scanner_lists_only_todays_showtimes_and_preselects_the_next_one(): void
    {
        $booking = $this->makeBooking();
        $checker = $this->staffFor($booking, User::ROLE_TICKET_CHECKER);
        $tomorrow = $booking->showtime;
        $today = $tomorrow->replicate();
        $today->starts_at = now()->addMinutes(20);
        $today->ends_at = now()->addMinutes(110);
        $today->save();

        $this->actingAs($checker)->get(route('staff.scanner'))
            ->assertOk()
            ->assertViewHas('showtimes', fn ($showtimes) => $showtimes->contains('id', $today->id) && ! $showtimes->contains('id', $tomorrow->id))
            ->assertViewHas('defaultShowtimeId', $today->id);
    }

    /** @return array{0: Booking, 1: User} */
    private function paidByTransfer(): array
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $staff = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        app(PaymentService::class)->confirmBankTransfer($payment, $staff);
        $this->assertSame('paid', $booking->fresh()->payment_status);

        return [$booking->fresh(), $staff];
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        return $admin;
    }

    private function staffFor(Booking $booking, string $role): User
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_active' => true, 'role' => $role])->save();
        $staff->cinemas()->attach($booking->showtime->room->cinema_id);

        return $staff;
    }
}
