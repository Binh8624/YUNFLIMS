<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Các điểm vô lý tìm được khi thử phá lại toàn bộ web sau khi gộp lên main (22/12/2026).
 */
class RetestFixesTest extends TestCase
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

    private function user(string $role = User::ROLE_CUSTOMER, ?int $cinemaId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'role' => $role])->save();
        if ($cinemaId) {
            $user->cinemas()->attach($cinemaId);
        }

        return $user;
    }

    private function foodOrder(User $user, int $cinemaId, string $status = 'pending'): ConcessionOrder
    {
        return ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $user->id,
            'cinema_id' => $cinemaId,
            'customer_name' => $user->name,
            'total_amount' => 55000,
            'status' => $status,
            'fulfillment_status' => 'pending',
        ]);
    }

    /** Điểm 2: khách tự hủy được đơn đồ ăn chưa trả tiền; giao dịch chuyển khoản đang chờ bị đóng. */
    public function test_customer_can_cancel_own_unpaid_food_order(): void
    {
        $booking = $this->makeBooking();
        $cinemaId = $booking->showtime->room->cinema_id;
        $order = $this->foodOrder($booking->user, $cinemaId);
        $payment = app(PaymentService::class)->initiateForConcessionOrder($order, 'vietqr', 'vietqr');

        $this->actingAs($this->user())->post(route('concession-orders.cancel', $order))->assertForbidden();

        $this->actingAs($booking->user)->get(route('concession-orders.show', $order))->assertSee('Hủy đơn');
        $this->actingAs($booking->user)->post(route('concession-orders.cancel', $order))
            ->assertRedirect(route('concession-orders.show', $order));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);

        $paid = $this->foodOrder($booking->user, $cinemaId, 'paid');
        $this->actingAs($booking->user)->post(route('concession-orders.cancel', $paid))->assertSessionHasErrors('order');
        $this->assertSame('paid', $paid->fresh()->status);
    }

    /** Điểm 3: chọn ghế để trống một ghế lẻ thì được báo ngay ở bước chọn ghế. */
    public function test_seat_check_warns_about_a_lone_empty_seat(): void
    {
        $booking = $this->makeBooking(); // A1, A2 đang được giữ; A3, A4 còn trống.
        $other = $this->user();
        $seatId = fn (string $code) => Seat::where('room_id', $booking->showtime->room_id)->where('seat_code', $code)->value('id');

        $this->actingAs($other)->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$seatId('A4')]])
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('isolatedSeatIds', [$seatId('A3')])
            ->assertJson(fn ($json) => $json->where('singleSeatMessage', fn ($message) => str_contains($message, 'A3'))->etc());

        $this->actingAs($other)->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$seatId('A3'), $seatId('A4')]])
            ->assertOk()
            ->assertJsonPath('singleSeatMessage', null);
    }

    /** Điểm 5: chỉ bàn giao tiền cho người giữ két (bán vé, quản lý). */
    public function test_cash_handover_only_goes_to_cash_handling_staff(): void
    {
        $booking = $this->makeBooking();
        $cinemaId = $booking->showtime->room->cinema_id;
        $seller = $this->user(User::ROLE_TICKET_SELLER, $cinemaId);
        $checker = $this->user(User::ROLE_TICKET_CHECKER, $cinemaId);
        $manager = $this->user(User::ROLE_BRANCH_MANAGER, $cinemaId);
        $shift = $this->openShift($seller, $cinemaId);

        $this->actingAs($seller)->get(route('staff.shifts.index'))
            ->assertSee($manager->name)
            ->assertDontSee('value="'.$checker->id.'"', false);

        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0, 'handed_to' => $checker->id])
            ->assertSessionHasErrors('handed_to');
        $this->assertNull($shift->fresh()->closed_at);

        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0, 'handed_to' => $manager->id])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($shift->fresh()->closed_at);
    }

    /** Điểm 6: bấm hủy một suất đã bán vé thì được đưa tới trang hủy đúng suất đó, và chỉ suất đó bị hủy. */
    public function test_single_sold_showtime_can_be_cancelled(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'cash_counter', 'hold_expires_at' => null]);
        $showtime = $booking->showtime;
        $sibling = Showtime::create([
            'movie_id' => $showtime->movie_id,
            'room_id' => $showtime->room_id,
            'format_id' => $showtime->format_id,
            'starts_at' => $showtime->starts_at->copy()->addHours(3),
            'ends_at' => $showtime->ends_at->copy()->addHours(3),
            'price' => 80000,
            'status' => 'scheduled',
        ]);
        $admin = $this->user(User::ROLE_SUPER_ADMIN);

        $this->actingAs($admin)->delete(route('admin.showtimes.destroy', $showtime))
            ->assertRedirect(route('admin.rooms.cancel-showtimes', ['room' => $showtime->room_id, 'showtime' => $showtime->id]));
        $this->assertSame('scheduled', $showtime->fresh()->status);

        $this->actingAs($admin)->get(route('admin.rooms.cancel-showtimes', ['room' => $showtime->room_id, 'showtime' => $showtime->id]))
            ->assertOk()
            ->assertSee('Chỉ hủy một suất')
            ->assertSee('Hủy suất này và hoàn tiền');

        $this->actingAs($admin)->post(route('admin.rooms.cancel-showtimes.store', $showtime->room_id), [
            'from' => $showtime->starts_at->toDateString(),
            'to' => $showtime->starts_at->toDateString(),
            'showtime' => $showtime->id,
            'expected_count' => 1,
            'reason' => 'Máy chiếu hỏng',
            'confirm_text' => 'HỦY',
        ])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $showtime->fresh()->status);
        $this->assertSame('scheduled', $sibling->fresh()->status);
    }

    /** Điểm 7: trang tra vé hướng dẫn ra quầy in vé giấy và không lộ số ghế cho người lạ. */
    public function test_public_verify_page_uses_paper_ticket_wording_and_hides_seats(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'hold_expires_at' => null]);

        $this->get(route('tickets.verify', $booking->booking_code))
            ->assertOk()
            ->assertSee('ra quầy để in vé giấy')
            ->assertDontSee('mã QR riêng của từng ghế')
            ->assertDontSee('A1, A2');

        $this->actingAs($booking->user)->get(route('tickets.verify', $booking->booking_code))->assertSee('A1, A2');
    }

    /** Điểm 8: nhân viên tìm được đơn bằng mã đặt vé và thông báo xác nhận nêu cả mã đặt vé. */
    public function test_transfer_list_finds_booking_code_and_confirmation_names_it(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $seller = $this->user(User::ROLE_TICKET_SELLER, $booking->showtime->room->cinema_id);

        $this->actingAs($seller)->get(route('staff.transfers.index', ['search' => str_replace('-', '', $booking->booking_code)]))
            ->assertSee($booking->booking_code);

        $this->actingAs($seller)->post(route('staff.transfers.confirm', $payment))
            ->assertSessionHas('success', fn ($message) => str_contains($message, $booking->booking_code));
    }

    /** Điểm 9, 11, 20: thông báo lỗi bằng tiếng Việt, đơn đồ ăn trống, loại vé cho ghế ngoài đơn. */
    public function test_error_messages_are_vietnamese_and_foreign_seats_are_refused(): void
    {
        $booking = $this->makeBooking();
        $seatIds = $booking->bookingSeats->pluck('seat_id');

        $this->actingAs($this->user())->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$seatIds[0], $seatIds[0], $seatIds[0]]])
            ->assertStatus(422)
            ->assertJson(fn ($json) => $json->where('message', fn ($message) => str_contains($message, 'lỗi khác') && ! str_contains($message, 'more'))->etc());

        $this->actingAs($booking->user)->post(route('concession-orders.store'), ['cinema_id' => $booking->showtime->room->cinema_id])
            ->assertSessionHasErrors(['items' => 'Vui lòng chọn ít nhất một sản phẩm.']);

        $foreign = Seat::where('room_id', $booking->showtime->room_id)->whereNotIn('id', $seatIds)->value('id');
        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$seatIds[0] => 'adult', $seatIds[1] => 'adult', $foreign => 'adult'],
        ])->assertSessionHasErrors('ticket_types');
    }

    /** Điểm 17, 18, 19: tên, email và ngày sinh vô lý bị từ chối. */
    public function test_absurd_names_emails_and_birth_dates_are_refused(): void
    {
        foreach (['😀', '<script>alert(1)</script>', 'A'] as $name) {
            $this->post(route('register'), [
                'name' => $name, 'email' => Str::random(8).'@example.com',
                'password' => 'Matkhau123', 'password_confirmation' => 'Matkhau123',
            ])->assertSessionHasErrors('name');
        }
        $this->post(route('register'), [
            'name' => 'Nguyễn Văn An', 'email' => 'abc@localhost',
            'password' => 'Matkhau123', 'password_confirmation' => 'Matkhau123',
        ])->assertSessionHasErrors('email');

        $customer = $this->user();
        $this->actingAs($customer)->put(route('profile.update'), [
            'name' => 'Nguyễn Văn An', 'email' => $customer->email, 'birth_date' => now()->subYears(5)->toDateString(),
        ])->assertSessionHasErrors('birth_date');
    }

    /** Điểm 21: đường dẫn có bộ lọc sai vẫn mở trang, không bị đá về trang trước. */
    public function test_public_pages_ignore_broken_filters(): void
    {
        $this->get('/showtimes?date=abc&cinema_id=999999')->assertOk();
        $this->get('/movies?genre[]=x&sort=drop')->assertOk();
        $this->get('/concessions?category=abc')->assertOk();
    }
}
