<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class TicketPdfTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function paid(): Booking
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'payment_method' => 'cash']);

        return $booking->fresh();
    }

    public function test_owner_downloads_a_real_pdf_with_ticket_details(): void
    {
        $booking = $this->paid();

        $response = $this->actingAs($booking->user)->get(route('bookings.ticket-pdf', $booking));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString($booking->booking_code, $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertGreaterThan(5000, strlen($response->getContent()), 'PDF phải chứa ảnh QR');
    }

    public function test_other_customers_and_unpaid_bookings_are_refused(): void
    {
        $booking = $this->paid();
        $stranger = User::factory()->create();
        $stranger->forceFill(['is_active' => true])->save();
        $this->actingAs($stranger)->get(route('bookings.ticket-pdf', $booking))->assertForbidden();

        $pending = $this->makeBooking();
        $this->actingAs($pending->user)->get(route('bookings.ticket-pdf', $pending))->assertNotFound();
    }

    public function test_staff_can_download_only_for_their_cinema(): void
    {
        $booking = $this->paid();
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill(['is_active' => true])->save();

        $this->actingAs($seller)->get(route('staff.bookings.ticket-pdf', $booking))->assertForbidden();

        $seller->cinemas()->sync([$booking->showtime->room->cinema_id]);
        $this->actingAs($seller)->get(route('staff.bookings.ticket-pdf', $booking))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_booking_page_shows_download_button_when_paid(): void
    {
        $booking = $this->paid();

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee(route('bookings.ticket-pdf', $booking), false);
    }
}
