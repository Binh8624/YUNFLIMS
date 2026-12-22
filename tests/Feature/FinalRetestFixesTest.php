<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Các lỗi tìm được ở đợt kiểm thử lần cuối (22/12/2026).
 */
class FinalRetestFixesTest extends TestCase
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

    private function staff(string $role, int $cinemaId): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'role' => $role])->save();
        $user->cinemas()->attach($cinemaId);

        return $user;
    }

    /** Lỗi 1: trang Ưu đãi liệt kê chương trình khuyến mãi đang chạy, ẩn mã riêng và mã hết lượt. */
    public function test_offers_page_lists_running_public_promotions(): void
    {
        $base = ['discount_type' => Promotion::TYPE_FIXED, 'discount_value' => 20000, 'is_active' => true,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek(), 'applies_to' => 'all', 'channel' => 'all'];
        Promotion::create(['name' => 'Giảm tuần lễ phim Việt', 'code' => 'PHIMVIET20'] + $base);
        Promotion::create(['name' => 'Mã riêng của khách', 'code' => 'RIENG1', 'owner_user_id' => User::factory()->create()->id] + $base);
        Promotion::create(['name' => 'Đã hết lượt', 'code' => 'HETLUOT', 'usage_limit' => 1, 'usage_count' => 1] + $base);
        Promotion::create(['name' => 'Chương trình cũ', 'code' => 'CTCU2025', 'ends_at' => now()->subDay()] + $base);

        $this->get(route('services.vouchers'))->assertOk()
            ->assertSee('Giảm tuần lễ phim Việt')->assertSee('PHIMVIET20')
            ->assertDontSee('RIENG1')->assertDontSee('HETLUOT')->assertDontSee('CTCU2025');
    }

    /** Lỗi 2: nhân viên bán vé không hủy được đơn đã trả tiền và được chỉ rõ phải nhờ ai. */
    public function test_seller_is_told_who_can_refund_a_paid_booking(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'cash', 'paid_at' => now()]);
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking->showtime->room->cinema_id);

        $this->actingAs($seller)->get(route('staff.bookings.show', $booking))->assertOk()
            ->assertSee('data-refund-hint', false)->assertSee('quản lý');
        $this->actingAs($seller)->post(route('staff.bookings.cancel', $booking), ['reason' => 'Khách đổi ý'])
            ->assertSessionHasErrors(['booking']);
        $this->assertSame('paid', $booking->fresh()->payment_status);
    }

    /** Lỗi 3: khách chưa chuyển tiền có thể bỏ mã QR để đổi mã giảm giá; người khác thì không. */
    public function test_customer_can_abandon_an_unpaid_bank_qr_to_change_the_discount(): void
    {
        $booking = $this->makeBooking();
        $customer = $booking->user;
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');

        $this->actingAs($customer)->get(route('payment.vietqr.show', $payment))->assertOk()
            ->assertSee('Bỏ mã QR này');
        $stranger = User::factory()->create();
        $stranger->forceFill(['is_active' => true])->save();
        $this->actingAs($stranger)->post(route('payment.vietqr.abandon', $payment))->assertForbidden();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $this->actingAs($customer)->post(route('payment.vietqr.abandon', $payment))
            ->assertRedirect(route('bookings.payment', $booking));
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertSame('pending', $booking->fresh()->payment_status);

        // Bấm lại lần nữa không đổi gì.
        $this->actingAs($customer)->post(route('payment.vietqr.abandon', $payment))->assertRedirect();
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
    }

    /** Lỗi 4: lịch sử thanh toán của khách không hiện mã nội bộ "Mã cổng". */
    public function test_payment_history_shows_plain_method_and_transfer_content(): void
    {
        $booking = $this->makeBooking();
        app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');

        $this->actingAs($booking->user)->get(route('payments.history'))->assertOk()
            ->assertSee('Cách trả')->assertSee('Nội dung chuyển khoản')->assertSee('Chuyển khoản ngân hàng')
            ->assertDontSee('Mã cổng')->assertDontSee('<th>Cổng</th>', false);
    }

    /** Lỗi 5 và 8: không còn chữ kỹ thuật ở trang thẻ quà tặng; đơn 0 đ ghi "Không cần thanh toán". */
    public function test_gift_card_text_and_free_booking_status_are_plain(): void
    {
        $this->get(route('services.gift-cards'))->assertOk()->assertDontSee('tích hợp');

        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'free', 'paid_at' => now()]);
        $this->actingAs($booking->user)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Không cần thanh toán');
    }

    /** Lỗi 9: app:doctor không bắt chạy chương trình nền khi email gửi ngay. */
    public function test_doctor_does_not_ask_for_a_queue_worker_when_mail_is_sent_immediately(): void
    {
        config(['queue.default' => 'database', 'mail.send_now' => true]);
        $this->artisan('app:doctor')->doesntExpectOutputToContain('cần chạy: php artisan queue:work');
    }
}
