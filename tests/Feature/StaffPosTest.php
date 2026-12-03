<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Payment;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class StaffPosTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    public function test_ticket_seller_can_sell_server_priced_seats_and_concessions_for_cash(): void
    {
        $existingBooking = $this->makeBooking();
        $showtime = $existingBooking->showtime;
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill([
            'is_active' => true,
            'cinema_id' => $showtime->room->cinema_id,
        ])->save();
        $product = ConcessionProduct::create([
            'name' => 'POS combo',
            'slug' => 'pos-combo-'.Str::lower(Str::random(8)),
            'price' => 50000,
            'stock_quantity' => 5,
            'is_active' => true,
        ]);
        $seatIds = Seat::where('room_id', $showtime->room_id)
            ->whereIn('seat_number', [3, 4])
            ->orderBy('seat_number')
            ->pluck('id')
            ->all();

        $this->actingAs($seller)
            ->get(route('staff.pos.showtimes.show', $showtime))
            ->assertOk()
            ->assertSee($product->name);
        $this->actingAs($seller)
            ->getJson(route('staff.pos.showtimes.seat-status', $showtime))
            ->assertOk()
            ->assertJsonFragment([
                'id' => $seatIds[0],
                'active' => true,
                'occupied' => false,
                'price' => 80000,
            ]);

        $response = $this->actingAs($seller)
            ->post(route('staff.pos.sales.store'), [
                'showtime_id' => $showtime->id,
                'seats' => $seatIds,
                'items' => [$product->id => 2],
                'price' => 1,
                'total_amount' => 1,
            ]);

        $booking = Booking::where('user_id', $seller->id)
            ->where('showtime_id', $showtime->id)
            ->firstOrFail();
        $response->assertRedirect(route('staff.pos.receipt', $booking));
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('cash', $booking->payment_method);
        $this->assertSame('160000.00', $booking->total_amount);
        $this->assertSame(2, BookingSeat::where('booking_id', $booking->id)->count());

        $order = ConcessionOrder::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('100000.00', $order->total_amount);
        $this->assertSame(3, $product->refresh()->stock_quantity);
        $this->assertSame(0, Payment::where('booking_id', $booking->id)->count());
    }

    public function test_ticket_seller_cannot_sell_at_an_unassigned_cinema(): void
    {
        $booking = $this->makeBooking();
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill([
            'is_active' => true,
            'cinema_id' => $booking->showtime->room->cinema_id + 1000,
        ])->save();

        $this->actingAs($seller)
            ->get(route('staff.pos.showtimes.show', $booking->showtime))
            ->assertForbidden();
    }

    public function test_pos_rejects_seats_already_sold_at_the_same_showtime(): void
    {
        $booking = $this->makeBooking();
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill([
            'is_active' => true,
            'cinema_id' => $booking->showtime->room->cinema_id,
        ])->save();
        $seatIds = $booking->bookingSeats()->pluck('seat_id')->all();

        $this->actingAs($seller)
            ->post(route('staff.pos.sales.store'), [
                'showtime_id' => $booking->showtime_id,
                'seats' => $seatIds,
            ])
            ->assertSessionHasErrors('seats');
    }
}
