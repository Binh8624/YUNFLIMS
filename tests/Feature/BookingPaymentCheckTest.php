<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/** Khách tự kiểm tra lại thanh toán khi IPN không về được (chạy local, đóng tab sớm). */
class BookingPaymentCheckTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payment.gateways.momo.enabled' => true,
            'payment.gateways.momo.partner_code' => 'MOMOTEST',
            'payment.gateways.momo.access_key' => 'ACCESS',
            'payment.gateways.momo.secret_key' => 'SECRET',
        ]);
        Mail::fake();
    }

    private function momoQueryResponse(Payment $payment, int $resultCode): array
    {
        return [
            'partnerCode' => 'MOMOTEST',
            'orderId' => $payment->order_ref,
            'requestId' => 'req',
            'amount' => (int) round((float) $payment->amount),
            'transId' => 4088878653,
            'resultCode' => $resultCode,
            'message' => 'ok',
        ];
    }

    public function test_booking_page_offers_check_for_pending_online_payment(): void
    {
        $booking = $this->makeBooking();
        app(PaymentService::class)->initiate($booking, 'momo', 'momo_wallet');

        $this->actingAs($booking->user)
            ->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee('Kiểm tra lại thanh toán');
    }

    public function test_check_confirms_booking_when_gateway_reports_success(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'momo', 'momo_wallet');
        Http::fake(['*' => Http::response($this->momoQueryResponse($payment, 0))]);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.check', $booking))
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->refresh()->status);
        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertNotNull($booking->paid_at);
    }

    public function test_check_keeps_hold_when_gateway_has_no_result_yet(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'momo', 'momo_wallet');
        Http::fake(['*' => Http::response($this->momoQueryResponse($payment, 1000))]);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.check', $booking))
            ->assertRedirect(route('bookings.show', $booking));

        $this->assertSame(Payment::STATUS_PENDING, $payment->refresh()->status);
        $this->assertSame('pending', $booking->refresh()->status);
    }

    public function test_other_customer_cannot_check_payment(): void
    {
        $booking = $this->makeBooking();
        app(PaymentService::class)->initiate($booking, 'momo', 'momo_wallet');
        Http::fake();

        $this->actingAs(tap(User::factory()->create(['role' => 'customer']), fn ($u) => $u->forceFill(['is_active' => true])->save()))
            ->post(route('bookings.payment.check', $booking))
            ->assertForbidden();
        Http::assertNothingSent();
    }
}
