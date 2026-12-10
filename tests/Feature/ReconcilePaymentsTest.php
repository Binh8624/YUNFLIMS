<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class ReconcilePaymentsTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    public function test_command_expires_hold_without_pending_payment_and_releases_seats(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['hold_expires_at' => now()->subMinute()]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('timeout', $booking->payment_status);
        $this->assertSame(0, BookingSeat::where('booking_id', $booking->id)->whereNull('released_at')->count());
    }

    public function test_expired_hold_is_not_released_while_gateway_payment_is_pending(): void
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');
        $booking->update(['hold_expires_at' => now()->subMinute()]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(Payment::STATUS_PENDING, $payment->refresh()->status);
        $this->assertSame('pending', $booking->refresh()->status);
        $this->assertSame(2, BookingSeat::where('booking_id', $booking->id)->whereNull('released_at')->count());
    }

    public function test_expired_vnpay_hold_is_confirmed_when_querydr_finds_a_successful_payment(): void
    {
        config([
            'payment.gateways.vnpay.enabled' => true,
            'payment.gateways.vnpay.tmn_code' => 'TESTTMN',
            'payment.gateways.vnpay.hash_secret' => 'testsecret',
        ]);
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_qr');
        $payment->forceFill(['created_at' => now()->subMinutes(3)])->save();
        $booking->update(['hold_expires_at' => now()->subMinute()]);

        $response = [
            'vnp_ResponseId' => 'R1',
            'vnp_Command' => 'querydr',
            'vnp_ResponseCode' => '00',
            'vnp_Message' => 'QueryDR Success',
            'vnp_TmnCode' => 'TESTTMN',
            'vnp_TxnRef' => $payment->order_ref,
            'vnp_Amount' => (string) (int) round((float) $payment->amount * 100),
            'vnp_BankCode' => 'NCB',
            'vnp_PayDate' => now()->format('YmdHis'),
            'vnp_TransactionNo' => '12345678',
            'vnp_TransactionType' => '01',
            'vnp_TransactionStatus' => '00',
            'vnp_OrderInfo' => 'Thanh toan',
            'vnp_PromotionCode' => '',
            'vnp_PromotionAmount' => '',
        ];
        // Chuỗi ký của phản hồi querydr: các trường nối bằng "|" theo thứ tự tài liệu VNPay.
        $response['vnp_SecureHash'] = hash_hmac('sha512', implode('|', array_values($response)), 'testsecret');
        Http::fake(['*' => Http::response($response)]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->status);
        $this->assertSame('12345678', $payment->transaction_code);
        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame(2, BookingSeat::where('booking_id', $booking->id)->whereNull('released_at')->count());
    }

    public function test_vnpay_querydr_with_bad_signature_does_not_confirm(): void
    {
        config([
            'payment.gateways.vnpay.enabled' => true,
            'payment.gateways.vnpay.tmn_code' => 'TESTTMN',
            'payment.gateways.vnpay.hash_secret' => 'testsecret',
        ]);
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'vnpay', 'vnpay_qr');
        $payment->forceFill(['created_at' => now()->subMinutes(3)])->save();

        Http::fake(['*' => Http::response([
            'vnp_TxnRef' => $payment->order_ref,
            'vnp_Amount' => (int) round((float) $payment->amount * 100),
            'vnp_ResponseCode' => '00',
            'vnp_TransactionStatus' => '00',
            'vnp_SecureHash' => str_repeat('0', 128),
        ])]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(Payment::STATUS_PENDING, $payment->refresh()->status);
        $this->assertSame('pending', $booking->refresh()->payment_status);
    }
}