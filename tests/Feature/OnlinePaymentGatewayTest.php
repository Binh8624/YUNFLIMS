<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Mail\ConcessionOrderPaidMail;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Payment\MockGateway;
use App\Services\Payment\MomoGateway;
use App\Services\Payment\PaymentService;
use App\Services\Payment\VnpayGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Kiểm thử tích hợp cổng thanh toán bằng chữ ký tính độc lập theo tài liệu VNPay/MoMo.
 * Không gọi máy chủ thật: đây KHÔNG thay thế việc thử callback trên sandbox.
 */
class OnlinePaymentGatewayTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private const VNPAY_SECRET = 'VNPAYTESTSECRET';
    private const MOMO_SECRET = 'MOMOTESTSECRET';
    private const MOMO_ACCESS = 'MOMOACCESS';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payment.gateways.vnpay.enabled' => true,
            'payment.gateways.vnpay.tmn_code' => 'TESTTMN1',
            'payment.gateways.vnpay.hash_secret' => self::VNPAY_SECRET,
            'payment.gateways.momo.enabled' => true,
            'payment.gateways.momo.partner_code' => 'MOMOTEST',
            'payment.gateways.momo.access_key' => self::MOMO_ACCESS,
            'payment.gateways.momo.secret_key' => self::MOMO_SECRET,
        ]);
        Mail::fake();
    }

    private function vnpayIpn(Payment $payment, array $overrides = []): array
    {
        $params = array_merge([
            'vnp_Amount' => (string) ((int) round((float) $payment->amount * 100)),
            'vnp_BankCode' => 'NCB',
            'vnp_OrderInfo' => 'Thanh toan',
            'vnp_PayDate' => now()->format('YmdHis'),
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => 'TESTTMN1',
            'vnp_TransactionNo' => '14000001',
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => $payment->order_ref,
        ], $overrides);
        ksort($params);
        $params['vnp_SecureHash'] = hash_hmac(
            'sha512',
            http_build_query($params, '', '&', PHP_QUERY_RFC1738),
            self::VNPAY_SECRET
        );

        return $params;
    }

    private function momoIpn(Payment $payment, array $overrides = []): array
    {
        $payload = array_merge([
            'partnerCode' => 'MOMOTEST',
            'orderId' => $payment->order_ref,
            'requestId' => (string) Str::uuid(),
            'amount' => (int) round((float) $payment->amount),
            'orderInfo' => 'Thanh toan',
            'orderType' => 'momo_wallet',
            'transId' => 4088878653,
            'resultCode' => 0,
            'message' => 'Thành công.',
            'payType' => 'qr',
            'responseTime' => 1721720663942,
            'extraData' => '',
        ], $overrides);
        $raw = 'accessKey='.self::MOMO_ACCESS
            .'&amount='.$payload['amount']
            .'&extraData='.$payload['extraData']
            .'&message='.$payload['message']
            .'&orderId='.$payload['orderId']
            .'&orderInfo='.$payload['orderInfo']
            .'&orderType='.$payload['orderType']
            .'&partnerCode='.$payload['partnerCode']
            .'&payType='.$payload['payType']
            .'&requestId='.$payload['requestId']
            .'&responseTime='.$payload['responseTime']
            .'&resultCode='.$payload['resultCode']
            .'&transId='.$payload['transId'];
        $payload['signature'] = hash_hmac('sha256', $raw, self::MOMO_SECRET);

        return $payload;
    }

    public function test_vnpay_payment_url_is_signed_and_expires_with_the_seat_hold(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_qr');

        $url = app(VnpayGateway::class)->createPaymentUrl($payment);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $hash = $query['vnp_SecureHash'];
        unset($query['vnp_SecureHash']);
        ksort($query);

        $this->assertSame(hash_hmac('sha512', http_build_query($query, '', '&', PHP_QUERY_RFC1738), self::VNPAY_SECRET), $hash);
        $this->assertSame('VNPAYQR', $query['vnp_BankCode']);
        $this->assertSame((string) ((int) round((float) $payment->amount * 100)), $query['vnp_Amount']);
        $this->assertSame(
            $booking->hold_expires_at->copy()->setTimezone('Asia/Ho_Chi_Minh')->format('YmdHis'),
            $query['vnp_ExpireDate']
        );
        $this->assertSame($query['vnp_CreateDate'], $payment->fresh()->request_payload['vnp_CreateDate']);
    }

    public function test_vnpay_ipn_confirms_once_and_answers_with_vnpay_codes(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_card');
        $ipn = $this->vnpayIpn($payment);

        $this->getJson(route('payment.webhook', ['gateway' => 'vnpay']).'?'.http_build_query($ipn))
            ->assertOk()
            ->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);

        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('14000001', $payment->fresh()->transaction_code);
        Mail::assertSent(BookingConfirmedMail::class, 1);
        $this->assertSame(EmailLog::STATUS_SENT, EmailLog::where('booking_id', $booking->id)->value('status'));

        // VNPay gửi lại IPN: không xử lý lặp, không gửi email trùng.
        $this->getJson(route('payment.webhook', ['gateway' => 'vnpay']).'?'.http_build_query($ipn))
            ->assertExactJson(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        Mail::assertSent(BookingConfirmedMail::class, 1);
        $this->assertSame(1, EmailLog::where('booking_id', $booking->id)->count());
    }

    public function test_vnpay_ipn_rejects_bad_signature_amount_and_unknown_order(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_card');
        $url = route('payment.webhook', ['gateway' => 'vnpay']);

        $tampered = $this->vnpayIpn($payment);
        $tampered['vnp_Amount'] = '100';
        $this->getJson($url.'?'.http_build_query($tampered))->assertJson(['RspCode' => '97']);

        $wrongAmount = $this->vnpayIpn($payment, ['vnp_Amount' => '100']);
        $this->getJson($url.'?'.http_build_query($wrongAmount))->assertJson(['RspCode' => '04']);

        $unknown = $this->vnpayIpn($payment, ['vnp_TxnRef' => 'YF-NOT-EXIST']);
        $this->getJson($url.'?'.http_build_query($unknown))->assertJson(['RspCode' => '01']);

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame('pending', $booking->fresh()->payment_status);
        Mail::assertNothingSent();
    }

    public function test_vnpay_customer_cancel_marks_payment_failed_but_keeps_hold_for_retry(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_card');

        $this->actingAs($booking->user)
            ->get(route('payment.return', ['gateway' => 'vnpay']).'?'.http_build_query(
                $this->vnpayIpn($payment, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02', 'vnp_TransactionNo' => '0'])
            ))
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHasErrors('payment');

        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_momo_create_request_is_signed_and_customer_is_redirected_to_pay_url(): void
    {
        $booking = $this->makeBooking();
        Http::fake([
            'test-payment.momo.vn/v2/gateway/api/create' => Http::response([
                'partnerCode' => 'MOMOTEST',
                'resultCode' => 0,
                'message' => 'Thành công.',
                'payUrl' => 'https://test-payment.momo.vn/v2/gateway/pay?t=abc',
            ]),
        ]);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'momo', 'method' => 'momo_wallet'])
            ->assertRedirect('https://test-payment.momo.vn/v2/gateway/pay?t=abc');

        $payment = Payment::where('booking_id', $booking->id)->firstOrFail();
        Http::assertSent(function (HttpRequest $request) use ($payment) {
            $body = $request->data();
            $raw = 'accessKey='.self::MOMO_ACCESS.'&amount='.$body['amount'].'&extraData='.$body['extraData']
                .'&ipnUrl='.$body['ipnUrl'].'&orderId='.$body['orderId'].'&orderInfo='.$body['orderInfo']
                .'&partnerCode='.$body['partnerCode'].'&redirectUrl='.$body['redirectUrl']
                .'&requestId='.$body['requestId'].'&requestType='.$body['requestType'];

            return $body['orderId'] === $payment->order_ref
                && $body['requestType'] === 'captureWallet'
                && $body['amount'] === (int) round((float) $payment->amount)
                && $body['ipnUrl'] === route('payment.webhook', ['gateway' => 'momo'])
                && hash_equals(hash_hmac('sha256', $raw, self::MOMO_SECRET), $body['signature']);
        });
    }

    public function test_momo_unreachable_shows_error_instead_of_fake_success(): void
    {
        $booking = $this->makeBooking();
        Http::fake(['*' => Http::response(['resultCode' => 99, 'message' => 'Lỗi hệ thống'], 500)]);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'momo'])
            ->assertRedirect(route('bookings.payment', $booking))
            ->assertSessionHasErrors('payment');

        $this->assertSame('pending', $booking->fresh()->payment_status);
    }

    public function test_momo_ipn_confirms_booking_and_returns_204(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'momo', 'momo_wallet');

        $forged = $this->momoIpn($payment);
        $forged['resultCode'] = 0;
        $forged['amount'] = 1000;
        $this->postJson(route('payment.webhook', ['gateway' => 'momo']), $forged)->assertNoContent();
        $this->assertSame('pending', $booking->fresh()->payment_status);

        $this->postJson(route('payment.webhook', ['gateway' => 'momo']), $this->momoIpn($payment))->assertNoContent();

        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertSame('4088878653', $payment->fresh()->transaction_code);
        $this->assertSame(PaymentEvent::OUTCOME_INVALID_SIGNATURE, PaymentEvent::where('payment_id', $payment->id)->oldest('id')->value('outcome'));
        Mail::assertSent(BookingConfirmedMail::class, 1);
    }

    public function test_success_after_timeout_is_recorded_for_refund_and_does_not_reissue_seats(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_card');
        $booking->update(['hold_expires_at' => now()->subMinute()]);
        $payment->forceFill(['created_at' => now()->subHour()])->save();
        Http::fake(['*' => Http::response([], 500)]);

        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(Payment::STATUS_TIMEOUT, $payment->fresh()->status);
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(0, BookingSeat::where('booking_id', $booking->id)->whereNull('released_at')->count());

        $this->getJson(route('payment.webhook', ['gateway' => 'vnpay']).'?'.http_build_query($this->vnpayIpn($payment)))
            ->assertJson(['RspCode' => '02']);

        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->fresh()->status);
        $this->assertTrue($payment->fresh()->gateway_response['late_success']);
        $this->assertSame('cancelled', $booking->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_standalone_food_order_can_be_paid_online_and_gets_its_own_email(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true])->save();
        $cinema = Cinema::create(['name' => 'Food '.Str::random(6), 'address' => '1 Test', 'city' => 'Hà Nội', 'is_active' => true]);
        $order = ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $user->id,
            'cinema_id' => $cinema->id,
            'total_amount' => 85000,
            'status' => 'pending',
            'fulfillment_status' => 'pending',
        ]);
        $other = User::factory()->create();
        $other->forceFill(['is_active' => true])->save();

        $this->actingAs($other)->post(route('concession-orders.pay', $order), ['gateway' => 'mock'])->assertForbidden();

        $this->actingAs($user)->get(route('concession-orders.show', $order))->assertOk()->assertSee('Ví MoMo')->assertDontSee('mô phỏng');
        // Khách hàng không dùng được cổng mô phỏng; nhân viên thử hệ thống thì được.
        $this->actingAs($user)->post(route('concession-orders.pay', $order), ['gateway' => 'mock'])->assertSessionHasErrors('gateway');
        $user->forceFill(['role' => User::ROLE_TICKET_SELLER])->save();
        $response = $this->actingAs($user)->post(route('concession-orders.pay', $order), ['gateway' => 'mock']);
        $payment = Payment::where('concession_order_id', $order->id)->firstOrFail();
        $response->assertRedirect(route('payment.mock.checkout', $payment));
        $this->assertNull($payment->booking_id);
        $this->assertSame('85000.00', $payment->amount);

        $this->actingAs($user)
            ->post(route('payment.mock.simulate', $payment), ['result' => 'success'])
            ->assertRedirect();
        $this->actingAs($user)
            ->get(route('payment.return', ['gateway' => 'mock']).'?'.http_build_query($this->signedMock($payment)))
            ->assertRedirect(route('concession-orders.show', $order));

        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertSame('mock', $order->payment_method);
        Mail::assertSent(ConcessionOrderPaidMail::class, 1);

        $this->actingAs($user)->get(route('payments.history'))->assertOk()->assertSee($payment->order_ref);
        $this->actingAs($other)->get(route('payments.history'))->assertOk()->assertDontSee($payment->order_ref);
    }

    public function test_gateways_without_credentials_are_hidden_and_reject_callbacks(): void
    {
        config(['payment.gateways.momo.secret_key' => null]);
        $names = array_column(app(PaymentService::class)->enabledGateways(), 'name');

        $this->assertNotContains('momo', $names);
        $this->postJson(route('payment.webhook', ['gateway' => 'momo']), ['orderId' => 'x'])->assertNotFound();
    }

    private function signedMock(Payment $payment): array
    {
        $payload = [
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'MOCK-RETURN',
            'amount' => (string) $payment->amount,
            'status' => 'success',
            'nonce' => Str::random(6),
        ];
        $payload['signature'] = (new MockGateway)->sign($payload);

        return $payload;
    }
}
