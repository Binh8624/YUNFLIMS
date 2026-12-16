<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConcessionOrderingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_standalone_order_uses_database_price_and_keeps_payment_pending(): void
    {
        $user = $this->activeCustomer();
        $product = $this->product('Bắp rang', '4.50');
        $cinema = $this->cinema();

        $this->actingAs($user)
            ->post(route('concession-orders.store'), [
                'items' => [$product->id => 2],
                'cinema_id' => $cinema->id,
                'total_amount' => 0.01,
            ])
            ->assertRedirect();

        $order = ConcessionOrder::query()->where('user_id', $user->id)->sole();
        $this->assertNull($order->booking_id);
        $this->assertSame('pending', $order->status);
        $this->assertSame('9.00', $order->total_amount);
        $this->assertDatabaseHas('concession_order_items', [
            'concession_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => '4.50',
            'line_total' => '9.00',
        ]);
    }

    public function test_booking_concession_is_priced_separately_and_settled_with_booking(): void
    {
        [$user, $booking] = $this->bookingFixture();
        $user->forceFill(['role' => User::ROLE_TICKET_SELLER])->save(); // thanh toán mô phỏng chỉ cho nhân viên thử
        $product = $this->product('Nước ngọt', '3.25');
        Mail::fake();

        $this->actingAs($user)
            ->post(route('bookings.concessions.store', $booking), [
                'items' => [$product->id => 2],
                'price' => 0.01,
            ])
            ->assertRedirect(route('bookings.payment', $booking));

        $order = ConcessionOrder::query()->where('booking_id', $booking->id)->sole();
        $this->assertSame('80000.00', $booking->fresh()->total_amount);
        $this->assertSame('6.50', $order->total_amount);
        $this->assertSame('6.50', $order->items()->sole()->line_total);

        $this->post(route('bookings.payment.process', $booking), [
            'payment_method' => 'mock_test',
        ])->assertRedirect(route('bookings.show', $booking));

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('80000.00', $booking->fresh()->total_amount);
        Mail::assertSent(BookingConfirmedMail::class);
    }

    public function test_expired_booking_cancels_attached_concession_order(): void
    {
        [$user, $booking] = $this->bookingFixture();
        $user->forceFill(['role' => User::ROLE_TICKET_SELLER])->save(); // thanh toán mô phỏng chỉ cho nhân viên thử
        $product = $this->product('Nước', '2.00');
        $order = $this->pendingOrder($user, $booking, $product);
        $booking->update(['hold_expires_at' => now()->subSecond()]);

        $this->actingAs($user)
            ->post(route('bookings.payment.process', $booking))
            ->assertSessionHasErrors('payment');

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('timeout', $booking->fresh()->payment_status);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->fulfillment_status);
    }

    public function test_customer_cannot_attach_concessions_to_another_customers_booking(): void
    {
        [, $booking] = $this->bookingFixture();
        $otherUser = $this->activeCustomer();
        $product = $this->product('Nước', '2.00');

        $this->actingAs($otherUser)
            ->post(route('bookings.concessions.store', $booking), [
                'items' => [$product->id => 1],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('concession_orders', [
            'booking_id' => $booking->id,
        ]);
    }

    private function activeCustomer(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true])->save();

        return $user;
    }

    private function product(string $name, string $price): ConcessionProduct
    {
        return ConcessionProduct::create([
            'name' => $name,
            'category' => 'food',
            'price' => $price,
            'is_active' => true,
        ]);
    }

    private function cinema(): Cinema
    {
        return Cinema::create([
            'name' => 'Pickup cinema '.Str::random(8),
            'address' => 'Test address',
            'city' => 'Hà Nội',
            'is_active' => true,
        ]);
    }

    private function pendingOrder(User $user, Booking $booking, ConcessionProduct $product): ConcessionOrder
    {
        $order = ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'total_amount' => $product->price,
            'status' => 'pending',
            'fulfillment_status' => 'pending',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => $product->price,
            'line_total' => $product->price,
        ]);

        return $order;
    }

    private function bookingFixture(): array
    {
        $user = $this->activeCustomer();
        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = Cinema::create([
            'name' => 'Concession cinema '.Str::random(8),
            'address' => 'Test address',
            'city' => 'Hà Nội',
            'is_active' => true,
        ]);
        $room = Room::create([
            'cinema_id' => $cinema->id,
            'room_code' => 'C'.Str::upper(Str::random(10)),
            'name' => 'Concession room',
            'format_id' => $format->id,
            'total_seats' => 1,
            'is_active' => true,
        ]);
        $movie = Movie::create([
            'title' => 'Concession movie '.Str::random(8),
            'genre' => 'Drama',
            'duration' => 90,
            'status' => 'now_showing',
            'age_rating' => 'P',
            'format_id' => $format->id,
        ]);
        $startsAt = Carbon::now()->addDay();
        $showtime = Showtime::create([
            'movie_id' => $movie->id,
            'room_id' => $room->id,
            'format_id' => $format->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(90),
            'price' => 80000,
            'status' => 'scheduled',
        ]);
        $booking = Booking::create([
            'user_id' => $user->id,
            'showtime_id' => $showtime->id,
            'booking_code' => 'YF-'.Str::upper(Str::random(12)),
            'total_amount' => 80000,
            'status' => 'pending',
            'payment_status' => 'pending',
            'hold_expires_at' => now()->addMinutes(5),
        ]);

        return [$user, $booking];
    }
}
