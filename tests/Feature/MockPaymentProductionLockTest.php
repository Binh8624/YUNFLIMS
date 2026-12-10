<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * P0-4: cổng thanh toán mô phỏng phải bị khóa ở production kể cả khi .env bật nhầm.
 */
class MockPaymentProductionLockTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['payment.gateways.mock.enabled' => true]);
    }

    private function asProduction(): void
    {
        $this->app->detectEnvironment(static fn () => 'production');
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_mock_gateway_is_not_listed_in_production_even_if_env_enables_it(): void
    {
        $this->assertContains('mock', array_column(app(PaymentService::class)->enabledGateways(), 'name'));

        $this->asProduction();

        $this->assertFalse(PaymentService::mockAllowed());
        $this->assertNotContains('mock', array_column(app(PaymentService::class)->enabledGateways(), 'name'));
    }

    public function test_customer_cannot_start_a_mock_payment_in_production(): void
    {
        $booking = $this->makeBooking();
        $this->asProduction();

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'mock', 'method' => 'mock'])
            ->assertSessionHasErrors('gateway');

        $this->assertSame(0, Payment::where('booking_id', $booking->id)->count());
        $this->assertSame('pending', $booking->fresh()->payment_status);
    }

    public function test_existing_mock_payment_cannot_be_completed_in_production(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');

        $this->asProduction();

        $this->actingAs($booking->user)->get(route('payment.mock.checkout', $payment))->assertNotFound();
        $this->actingAs($booking->user)
            ->post(route('payment.mock.simulate', $payment), ['result' => 'success'])
            ->assertNotFound();

        // Callback được ký đúng bằng secret mock vẫn bị từ chối.
        $payload = [
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'MOCK-'.Str::upper(Str::random(8)),
            'amount' => (string) $payment->amount,
            'status' => 'success',
            'nonce' => 'abc',
        ];
        $payload['signature'] = app(MockGateway::class)->sign($payload);
        $this->post('/payment/webhook/mock', $payload)->assertNotFound();
        $this->assertFalse(app(MockGateway::class)->verifyCallback($payload)['signature_valid']);

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertSame('pending', $booking->fresh()->payment_status);
    }
}
