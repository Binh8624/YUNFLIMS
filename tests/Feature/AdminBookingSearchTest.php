<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class AdminBookingSearchTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    public function test_admin_can_search_bookings_by_phone_and_return_to_the_filtered_page(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();
        $booking = $this->makeBooking();
        $booking->user->update(['phone' => '0901234567']);

        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['search' => '09012', 'page' => 1]))
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('0901234567')
            ->assertSee(route('admin.bookings.show', [
                'booking' => $booking,
                'search' => '09012',
                'page' => 1,
            ]), false);

        $this->actingAs($admin)
            ->get(route('admin.bookings.show', [
                'booking' => $booking,
                'search' => '09012',
                'page' => 1,
            ]))
            ->assertOk()
            ->assertSee(route('admin.bookings.index', [
                'search' => '09012',
                'page' => 1,
            ]), false);
    }

    public function test_admin_cannot_cancel_booking_while_payment_is_pending(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();
        $booking = $this->makeBooking();
        app(PaymentService::class)->initiate($booking, 'mock', 'mock');

        $this->actingAs($admin)
            ->from(route('admin.bookings.show', $booking))
            ->patch(route('admin.bookings.cancel', $booking), ['reason' => 'Test cancellation'])
            ->assertSessionHasErrors('booking');

        $this->assertSame('pending', $booking->refresh()->status);
        $this->assertSame(2, $booking->bookingSeats()->whereNull('released_at')->count());
    }
}
