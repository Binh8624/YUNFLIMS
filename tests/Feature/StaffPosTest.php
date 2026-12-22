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

    private function sellerFor(?int $cinemaId): User
    {
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill(['is_active' => true])->save();
        if ($cinemaId) {
            $seller->cinemas()->sync([$cinemaId]);
        }

        return $seller;
    }

    public function test_ticket_seller_can_sell_server_priced_seats_and_concessions_for_cash(): void
    {
        $existingBooking = $this->makeBooking();
        $showtime = $existingBooking->showtime;
        $seller = $this->sellerFor($showtime->room->cinema_id);
        $product = ConcessionProduct::create([
            'name' => 'POS combo '.Str::random(6),
            'category' => 'combo',
            'price' => 50000,
            'is_active' => true,
        ]);
        $seatIds = Seat::where('room_id', $showtime->room_id)
            ->whereIn('seat_number', [3, 4])
            ->orderBy('seat_number')
            ->pluck('id')
            ->all();

        $this->actingAs($seller)
            ->get(route('staff.pos.index', [
                'cinema_id' => $showtime->room->cinema_id,
                'date' => $showtime->starts_at->toDateString(),
                'showtime_id' => $showtime->id,
            ]))
            ->assertOk()
            ->assertSee($product->name);

        $seatMap = $this->actingAs($seller)
            ->getJson(route('staff.pos.seats', $showtime))
            ->assertOk()
            ->json('seats');
        $firstSeat = collect($seatMap)->firstWhere('id', $seatIds[0]);
        $this->assertSame('available', $firstSeat['status']);
        $soldSeat = collect($seatMap)->firstWhere('id', $existingBooking->bookingSeats()->value('seat_id'));
        $this->assertSame('held', $soldSeat['status']);

        $requestKey = (string) Str::uuid();
        $this->openShift($seller, (int) $showtime->room->cinema_id);
        $response = $this->actingAs($seller)
            ->post(route('staff.pos.store'), [
                'cinema_id' => $showtime->room->cinema_id,
                'showtime_id' => $showtime->id,
                'seat_ids' => $seatIds,
                'customer_name' => 'Khách quầy',
                'customer_phone' => '0901234567',
                'items' => [$product->id => 2],
                'pos_request_key' => $requestKey,
                'total_amount' => 1,
            ]);

        $booking = Booking::where('pos_request_key', $requestKey)->firstOrFail();
        $response->assertRedirect(route('staff.bookings.show', $booking));
        $this->assertSame($seller->id, $booking->sold_by);
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('cash_counter', $booking->payment_method);
        $this->assertSame('160000.00', $booking->total_amount);
        $this->assertSame(2, BookingSeat::where('booking_id', $booking->id)->count());

        $order = ConcessionOrder::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('paid', $order->status);
        $this->assertSame('100000.00', $order->total_amount);
        $this->assertSame(0, Payment::where('booking_id', $booking->id)->count());
    }

    public function test_ticket_seller_cannot_sell_at_an_unassigned_cinema(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->sellerFor(null);

        $this->actingAs($seller)
            ->getJson(route('staff.pos.seats', $booking->showtime))
            ->assertForbidden();
    }

    public function test_pos_rejects_seats_already_held_at_the_same_showtime(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->sellerFor($booking->showtime->room->cinema_id);
        $this->openShift($seller, (int) $booking->showtime->room->cinema_id);

        $this->actingAs($seller)
            ->post(route('staff.pos.store'), [
                'cinema_id' => $booking->showtime->room->cinema_id,
                'showtime_id' => $booking->showtime_id,
                'seat_ids' => $booking->bookingSeats()->pluck('seat_id')->all(),
                'customer_name' => 'Khách quầy',
                'customer_phone' => '0901234567',
                'pos_request_key' => (string) Str::uuid(),
            ])
            ->assertSessionHasErrors('seat_ids');
    }
}
