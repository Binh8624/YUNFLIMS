<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\BankTransferGateway;
use App\Services\Payment\PaymentService;
use App\Services\Payment\VietQrPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Thanh toán chuyển khoản bằng mã VietQR, ẩn cổng mô phỏng với khách hàng
 * và sửa lỗi MoMo báo "không kết nối được" khi khách bấm lại.
 */
class BankTransferPaymentTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private const WEBHOOK_KEY = 'SEPAYTESTKEY';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payment.gateways.vietqr.enabled' => true,
            'payment.gateways.vietqr.bank_bin' => '970418',
            'payment.gateways.vietqr.bank_name' => 'BIDV',
            'payment.gateways.vietqr.account_no' => '1234567890',
            'payment.gateways.vietqr.account_name' => 'RAP YUNFLIMS',
            'payment.gateways.vietqr.webhook_key' => self::WEBHOOK_KEY,
            'payment.gateways.momo.enabled' => true,
            'payment.gateways.momo.partner_code' => 'MOMOTEST',
            'payment.gateways.momo.access_key' => 'MOMOACCESS',
            'payment.gateways.momo.secret_key' => 'MOMOSECRET',
        ]);
        Mail::fake();
    }

    public function test_vietqr_payload_follows_the_emvco_format_with_a_valid_checksum(): void
    {
        $payload = VietQrPayload::build('970418', '1234567890', 100000, 'YF12ABCDEFGHIJ');

        $this->assertStringStartsWith('000201010212', $payload);
        $this->assertStringContainsString('0010A000000727', $payload);
        $this->assertStringContainsString('0006970418', $payload);
        $this->assertStringContainsString('01101234567890', $payload);
        $this->assertStringContainsString('5406100000', $payload);
        $this->assertStringContainsString('0814YF12ABCDEFGHIJ', $payload);
        // CRC-16/CCITT-FALSE của "123456789" là 29B1 (giá trị kiểm chuẩn).
        $crc = new \ReflectionMethod(VietQrPayload::class, 'crc16');
        $this->assertSame('29B1', $crc->invoke(null, '123456789'));
        $this->assertSame($crc->invoke(null, substr($payload, 0, -4)), substr($payload, -4));
    }

    public function test_customer_never_sees_or_uses_the_mock_gateway(): void
    {
        $booking = $this->makeBooking();
        $customer = $booking->user;

        $this->actingAs($customer)->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertDontSee('mô phỏng')
            ->assertSee('Chuyển khoản ngân hàng (quét mã QR)')
            ->assertSee('Ví MoMo (quét mã hoặc mở ứng dụng)')
            ->assertDontSee('Ví MoMo · Ví MoMo');

        $this->actingAs($customer)->post(route('bookings.payment.process', $booking))->assertForbidden();
        $this->actingAs($customer)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'mock', 'method' => 'mock'])
            ->assertSessionHasErrors('gateway');
        $this->assertSame('pending', $booking->fresh()->payment_status);
    }

    public function test_staff_tester_still_sees_the_mock_gateway_on_a_local_machine(): void
    {
        $booking = $this->makeBooking();
        $booking->user->forceFill(['role' => User::ROLE_TICKET_SELLER])->save();

        $this->actingAs($booking->user)->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertSee('Cổng mô phỏng (chỉ nhân viên dùng thử)');
    }

    public function test_customer_gets_a_bank_qr_page_and_staff_confirms_the_transfer(): void
    {
        $booking = $this->makeBooking();
        $customer = $booking->user;

        $response = $this->actingAs($customer)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'vietqr', 'method' => 'vietqr']);
        $payment = Payment::where('booking_id', $booking->id)->sole();
        $response->assertRedirect(route('payment.vietqr.show', $payment));
        $content = BankTransferGateway::transferContent($payment);
        $this->assertSame(str_replace('-', '', $payment->order_ref), $content);

        $this->actingAs($customer)->get(route('payment.vietqr.show', $payment))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee($content)
            ->assertSee('1234567890')
            ->assertSee('RAP YUNFLIMS')
            ->assertSee(number_format((float) $payment->amount, 0, ',', '.'));
        $this->actingAs($customer)->getJson(route('payment.vietqr.status', $payment))
            ->assertJson(['paid' => false, 'waiting' => true]);

        // Khách khác không xem được mã của đơn này.
        $other = User::factory()->create();
        $other->forceFill(['is_active' => true])->save();
        $this->actingAs($other)->get(route('payment.vietqr.show', $payment))->assertForbidden();

        // Nhân viên bán vé của rạp thấy đơn trong mục "Chuyển khoản" và xác nhận.
        $staff = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        $this->actingAs($staff)->get(route('staff.transfers.index'))->assertOk()->assertSee($content);
        $this->actingAs($staff)->post(route('staff.transfers.confirm', $payment))
            ->assertRedirect(route('staff.transfers.index'))
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->fresh()->status);
        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->actingAs($customer)->getJson(route('payment.vietqr.status', $payment))
            ->assertJson(['paid' => true, 'waiting' => false, 'redirect' => route('bookings.show', $booking)]);

        // Bấm lại không xác nhận lần hai.
        $this->actingAs($staff)->post(route('staff.transfers.confirm', $payment))->assertSessionHas('warning');
    }

    public function test_staff_of_another_cinema_cannot_confirm_the_transfer(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $outsider = User::factory()->create();
        $outsider->forceFill(['is_active' => true, 'role' => User::ROLE_TICKET_SELLER])->save();

        $this->actingAs($outsider)->post(route('staff.transfers.confirm', $payment))->assertForbidden();
        $this->actingAs($booking->user)->post(route('staff.transfers.confirm', $payment))->assertForbidden();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
    }

    public function test_sepay_webhook_confirms_only_with_the_right_key_and_amount(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $body = fn (array $overrides = []) => array_merge([
            'id' => random_int(1000, 999999),
            'gateway' => 'BIDV',
            'accountNumber' => '1234567890',
            'content' => 'MBVCB.123 ' . strtolower(BankTransferGateway::transferContent($payment)) . ' chuyen tien ve phim',
            'transferType' => 'in',
            'transferAmount' => (int) $payment->amount,
            'referenceCode' => 'FT' . random_int(100000, 999999),
        ], $overrides);
        $url = route('payment.webhook', ['gateway' => 'vietqr']);

        $this->postJson($url, $body(), ['Authorization' => 'Apikey WRONG'])->assertOk();
        $this->postJson($url, $body(['transferAmount' => 1000]), ['Authorization' => 'Apikey ' . self::WEBHOOK_KEY])->assertOk();
        $this->postJson($url, $body(['transferType' => 'out']), ['Authorization' => 'Apikey ' . self::WEBHOOK_KEY])->assertOk();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $this->postJson($url, $body(), ['Authorization' => 'Apikey ' . self::WEBHOOK_KEY])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->fresh()->status);
        $this->assertSame('paid', $booking->fresh()->payment_status);
    }

    public function test_customer_cannot_self_refund_a_bank_transfer_but_staff_can(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vietqr', 'vietqr');
        $staff = $this->staffFor($booking, User::ROLE_TICKET_SELLER);
        app(PaymentService::class)->confirmBankTransfer($payment, $staff);
        $this->assertSame('paid', $booking->fresh()->payment_status);

        $this->actingAs($booking->user)->post(route('bookings.cancel', $booking))->assertSessionHasErrors('booking');
        $this->assertSame('paid', $booking->fresh()->payment_status);

        app(\App\Services\Booking\BookingCancellationService::class)->cancel($booking->fresh(), $staff, 'Khách xin hủy tại quầy');
        $this->assertSame('refunded', $booking->fresh()->payment_status);
    }

    public function test_switching_from_bank_transfer_to_momo_replaces_the_old_transaction(): void
    {
        $booking = $this->makeBooking();
        $customer = $booking->user;
        $this->actingAs($customer)->post(route('bookings.payment.process', $booking), ['gateway' => 'vietqr', 'method' => 'vietqr']);
        Http::fake(['*' => Http::response([
            'partnerCode' => 'MOMOTEST', 'resultCode' => 0, 'message' => 'Thành công.',
            'payUrl' => 'https://test-payment.momo.vn/v2/gateway/pay?t=abc',
        ])]);

        $this->actingAs($customer)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'momo', 'method' => 'momo_wallet'])
            ->assertRedirect('https://test-payment.momo.vn/v2/gateway/pay?t=abc');

        $payments = Payment::where('booking_id', $booking->id)->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame(Payment::STATUS_FAILED, $payments[0]->status);
        $this->assertSame('replaced', $payments[0]->gateway_response['reason']);
        $this->assertSame(Payment::STATUS_PENDING, $payments[1]->status);

        // Khách chuyển khoản muộn cho mã cũ: vẫn ghi nhận để rạp hoàn tiền, không mất dấu.
        $event = app(PaymentService::class)->confirmBankTransfer($payments[0], $this->staffFor($booking, User::ROLE_TICKET_SELLER));
        $this->assertSame(\App\Models\PaymentEvent::OUTCOME_LATE_SUCCESS, $event->currentOutcome);
    }

    public function test_pressing_momo_twice_reuses_the_same_payment_link(): void
    {
        $booking = $this->makeBooking();
        Http::fake(['*' => Http::response([
            'partnerCode' => 'MOMOTEST', 'resultCode' => 0, 'message' => 'Thành công.',
            'payUrl' => 'https://test-payment.momo.vn/v2/gateway/pay?t=first',
        ])]);

        foreach ([1, 2] as $attempt) {
            $this->actingAs($booking->user)
                ->post(route('bookings.payment.process', $booking), ['gateway' => 'momo', 'method' => 'momo_wallet'])
                ->assertRedirect('https://test-payment.momo.vn/v2/gateway/pay?t=first');
        }

        // Trước đây lần bấm thứ hai gửi lại đúng mã đơn cũ, MoMo báo trùng mã và web báo lỗi kết nối.
        Http::assertSentCount(1);
        $this->assertSame(1, Payment::where('booking_id', $booking->id)->count());
    }

    public function test_momo_failure_lets_the_next_press_create_a_fresh_order(): void
    {
        $booking = $this->makeBooking();
        Http::fakeSequence()
            ->push(['resultCode' => 41, 'message' => 'Trùng mã đơn hàng'], 200)
            ->push(['partnerCode' => 'MOMOTEST', 'resultCode' => 0, 'message' => 'Thành công.', 'payUrl' => 'https://test-payment.momo.vn/pay?t=ok'], 200);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'momo', 'method' => 'momo_wallet'])
            ->assertRedirect(route('bookings.payment', $booking))
            ->assertSessionHasErrors(['payment' => 'Ví MoMo đang bận nên chưa mở được trang thanh toán. Vui lòng bấm lại sau vài giây hoặc chọn cách thanh toán khác.']);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'momo', 'method' => 'momo_wallet'])
            ->assertRedirect('https://test-payment.momo.vn/pay?t=ok');

        $payments = Payment::where('booking_id', $booking->id)->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame(Payment::STATUS_FAILED, $payments[0]->status);
        $this->assertNotSame($payments[0]->order_ref, $payments[1]->order_ref);
    }

    private function staffFor($booking, string $role): User
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_active' => true, 'role' => $role])->save();
        $staff->cinemas()->attach($booking->showtime->room->cinema_id);

        return $staff;
    }
}
