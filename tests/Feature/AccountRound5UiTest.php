<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Đợt nâng cấp giao diện 5: trang Vé của tôi, trang tài khoản, bảng quản lý thành thẻ.
 */
class AccountRound5UiTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    public function test_my_tickets_shows_cards_with_counts_and_state(): void
    {
        $booking = $this->makeBooking();
        $booking->forceFill(['status' => 'confirmed', 'payment_status' => 'paid'])->save();
        $booking->showtime->forceFill([
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(2),
        ])->save();

        $response = $this->actingAs($booking->user)
            ->get(route('bookings.history'))
            ->assertOk()
            ->assertSee('Vé của tôi')
            ->assertSee('class="ticket-card is-upcoming"', false)
            ->assertSee('Sắp xem')
            ->assertSee('Mở vé')
            ->assertSee($booking->booking_code);

        $this->assertSame(1, $response->viewData('counts')['upcoming']);
        $this->assertSame(0, $response->viewData('counts')['cancelled']);

        $this->actingAs($booking->user)
            ->get(route('bookings.history', ['status' => 'cancelled']))
            ->assertOk()
            ->assertSee('Không có vé nào bị hủy.');
    }

    public function test_pending_ticket_offers_to_continue_payment(): void
    {
        $booking = $this->makeBooking();
        $booking->forceFill(['status' => 'pending', 'payment_status' => 'pending', 'hold_expires_at' => now()->addMinutes(5)])->save();

        $this->actingAs($booking->user)
            ->get(route('bookings.history'))
            ->assertOk()
            ->assertSee('Thanh toán tiếp')
            ->assertSee(route('bookings.payment', $booking), false);
    }

    public function test_profile_has_account_menu(): void
    {
        $booking = $this->makeBooking();

        $this->actingAs($booking->user)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('aria-label="Tài khoản"', false)
            ->assertSee(route('payments.history'), false)
            ->assertSee('Đăng xuất');
    }
}
