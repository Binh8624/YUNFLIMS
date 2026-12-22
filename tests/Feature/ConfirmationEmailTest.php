<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\EmailLog;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class ConfirmationEmailTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function paidBooking(): Booking
    {
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');
        $payload = [
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'MOCK-'.Str::random(8),
            'amount' => (string) $payment->amount,
            'status' => 'success',
            'nonce' => Str::random(6),
        ];
        $payload['signature'] = (new MockGateway)->sign($payload);
        $this->postJson(route('payment.webhook', ['gateway' => 'mock']), $payload)->assertOk();

        return $booking->fresh();
    }

    public function test_confirmation_email_contains_vietnamese_details_and_one_qr_for_the_booking(): void
    {
        Mail::fake();
        $booking = $this->paidBooking();

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($booking) {
            $html = $mail->render();

            return $mail->hasTo($booking->user->email)
                && str_contains($html, $booking->booking_code)
                && str_contains($html, $booking->showtime->movie->title)
                && str_contains($html, 'Địa chỉ rạp')
                && str_contains($html, 'Mã giao dịch')
                && str_contains($html, 'A1, A2')
                && substr_count($html, 'alt="Mã QR của đơn') === 1
                && ! str_contains($html, 'Mã QR vé ghế');
        });
        $log = EmailLog::where('booking_id', $booking->id)->sole();
        $this->assertSame(EmailLog::TRIGGER_AUTO, $log->trigger);
        $this->assertSame(EmailLog::STATUS_SENT, $log->status);
        $this->assertNotNull($log->sent_at);
    }

    public function test_resend_is_rate_limited_and_recorded(): void
    {
        Mail::fake();
        $booking = $this->paidBooking();
        $this->travel(2)->minutes();

        $this->actingAs($booking->user)
            ->post(route('bookings.confirmation-email.resend', $booking))
            ->assertSessionHas('success');
        Mail::assertSent(BookingConfirmedMail::class, 2);

        // Bấm lại ngay: bị chặn bởi thời gian chờ.
        $this->actingAs($booking->user)
            ->post(route('bookings.confirmation-email.resend', $booking))
            ->assertSessionHasErrors('email');
        Mail::assertSent(BookingConfirmedMail::class, 2);

        $this->assertSame(2, EmailLog::where('booking_id', $booking->id)->count());
        $this->assertSame(1, EmailLog::where('booking_id', $booking->id)->where('trigger', 'resend')->count());
        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertSee('Đã gửi vé qua email tới')
            ->assertSee('Chưa nhận được email? Gửi lại');
    }

    public function test_daily_resend_limit(): void
    {
        Mail::fake();
        $booking = $this->paidBooking();
        for ($i = 0; $i < 5; $i++) {
            $this->travel(2)->minutes();
            $this->actingAs($booking->user)
                ->post(route('bookings.confirmation-email.resend', $booking))
                ->assertSessionHas('success');
        }
        $this->travel(2)->minutes();
        $this->actingAs($booking->user)
            ->post(route('bookings.confirmation-email.resend', $booking))
            ->assertSessionHasErrors('email');
    }

    public function test_mail_failure_is_logged_without_breaking_payment(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP connection refused'));

        $booking = $this->paidBooking();

        $this->assertSame('paid', $booking->payment_status);
        $log = EmailLog::where('booking_id', $booking->id)->sole();
        // Lần đầu lỗi: vẫn để "đang chờ" để hệ thống tự gửi lại sau, đủ 3 lần lỗi mới tính là gửi lỗi.
        $this->assertSame(EmailLog::STATUS_QUEUED, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertStringContainsString('SMTP connection refused', $log->error);
    }
}
