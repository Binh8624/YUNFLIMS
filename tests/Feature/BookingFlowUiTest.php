<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Giao diện luồng đặt vé (đợt nâng cấp 1): thanh bước, thanh tổng tiền, trang thanh toán, vé điện tử.
 */
class BookingFlowUiTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    public function test_seat_page_shows_steps_zoom_controls_and_bottom_bar_timer(): void
    {
        $booking = $this->makeBooking();

        $this->actingAs($booking->user)->get(route('bookings.seats', $booking->showtime))
            ->assertOk()
            ->assertSee('aria-label="Các bước đặt vé"', false)
            ->assertSeeInOrder(['Chọn suất', 'Chọn ghế', 'Bắp nước &amp; thanh toán', 'Nhận vé'], false)
            ->assertSee('aria-current="step"', false)
            ->assertSee('data-seat-zoom="fit"', false)
            ->assertSee('Vừa màn hình')
            ->assertSee('class="hold-timer-pill"', false)
            ->assertSee('id="submit-booking"', false);
    }

    public function test_payment_page_has_summary_and_large_payment_buttons(): void
    {
        config([
            'payment.gateways.vietqr.enabled' => true,
            'payment.gateways.vietqr.bank_bin' => '970418',
            'payment.gateways.vietqr.bank_name' => 'BIDV',
            'payment.gateways.vietqr.account_no' => '1234567890',
            'payment.gateways.vietqr.account_name' => 'RAP YUNFLIMS',
        ]);
        $booking = $this->makeBooking();

        $this->actingAs($booking->user)->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertSee('Bắp nước &amp; thanh toán', false)
            ->assertSee('checkout-summary', false)
            ->assertSee('Tổng thanh toán')
            ->assertSee('160.000 đ')
            ->assertSee('class="pay-method"', false)
            ->assertSee('Chuyển khoản ngân hàng (quét mã QR)');
    }

    public function test_paid_booking_renders_as_e_ticket_with_qr_per_seat(): void
    {
        $booking = $this->makeBooking();
        $booking->forceFill(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'vietqr'])->save();
        $booking->bookingSeats()->get()->each(
            fn ($bookingSeat) => $bookingSeat->forceFill(['ticket_code' => 'TK-'.Str::upper(Str::random(12))])->save()
        );

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee('class="e-ticket"', false)
            ->assertSee('Vé đã xác nhận')
            ->assertSee('Mã QR của đơn '.$booking->booking_code)
            ->assertSee('Đưa mã này ra quầy vé để nhận vé giấy')
            ->assertDontSee('Mã QR riêng cho từng ghế')
            ->assertSee('Đã thanh toán')
            ->assertSee('Tải vé PDF');
    }
}
