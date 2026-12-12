<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class MomoPaymentFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.momo.partner_code' => 'MOMO_TEST',
            'services.momo.access_key' => 'access-test',
            'services.momo.secret_key' => 'secret-test',
            'services.momo.endpoint' => 'https://test-payment.momo.vn/v2/gateway/api/create',
            'services.momo.request_type' => 'captureWallet',
        ]);
    }

    public function test_customer_is_redirected_to_momo_with_a_signed_create_request(): void
    {
        [$user, $booking] = $this->bookingFixture();
        Http::fake([
            'test-payment.momo.vn/*' => Http::response([
                'resultCode' => 0,
                'payUrl' => 'https://test-payment.momo.vn/pay/123',
            ]),
        ]);

        $this->actingAs($user)
            ->post(route('bookings.payment.momo', $booking))
            ->assertRedirect('https://test-payment.momo.vn/pay/123');

        $booking->refresh();
        $this->assertSame('pending', $booking->status);
        $this->assertSame('momo', $booking->payment_method);
        $this->assertNotEmpty($booking->momo_request_id);

        Http::assertSent(function ($request) use ($booking) {
            $payload = $request->data();
            $signingString = implode('&', [
                'accessKey=access-test',
                'amount=80000',
                'extraData=',
                'ipnUrl='.route('bookings.momo.ipn'),
                'orderId='.$booking->booking_code,
                'orderInfo=Thanh toan ve xem phim '.$booking->booking_code,
                'partnerCode=MOMO_TEST',
                'redirectUrl='.route('bookings.momo.return', ['bookingCode' => $booking->booking_code]),
                'requestId='.$booking->momo_request_id,
                'requestType=captureWallet',
            ]);

            return $payload['signature'] === hash_hmac('sha256', $signingString, 'secret-test');
        });
    }

    public function test_valid_ipn_confirms_booking_and_invalid_signature_is_rejected(): void
    {
        [$user, $booking] = $this->bookingFixture();
        $booking->update([
            'payment_method' => 'momo',
            'momo_request_id' => (string) Str::uuid(),
        ]);
        $payload = [
            'accessKey' => 'access-test',
            'amount' => '80000',
            'extraData' => '',
            'message' => 'Successful.',
            'orderId' => $booking->booking_code,
            'orderInfo' => 'Thanh toan ve xem phim '.$booking->booking_code,
            'orderType' => 'momo_wallet',
            'partnerCode' => 'MOMO_TEST',
            'payType' => 'qr',
            'requestId' => $booking->momo_request_id,
            'responseTime' => (string) now()->valueOf(),
            'resultCode' => '0',
            'transId' => '123456789',
        ];
        $payload['signature'] = hash_hmac('sha256', $this->ipnSigningString($payload), 'secret-test');

        $invalidPayload = $payload;
        $invalidPayload['signature'] = 'invalid';
        $this->postJson(route('bookings.momo.ipn'), $invalidPayload)->assertStatus(400);
        $this->assertSame('pending', $booking->fresh()->status);
        $this->get(route('tickets.verify', $booking->booking_code))->assertNotFound();

        $this->postJson(route('bookings.momo.ipn'), $payload)
            ->assertOk()
            ->assertJsonPath('resultCode', 0);

        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('123456789', $booking->payment_reference);
        $this->assertStringContainsString('<svg', $booking->qr_code);
        $this->assertSame(10, $user->fresh()->loyalty_points);
        $this->get(route('tickets.verify', $booking->booking_code))
            ->assertOk()
            ->assertSee('Vé xem phim')
            ->assertSee('Vé đồ ăn')
            ->assertSee('MoMo test cinema');

        $this->postJson(route('bookings.momo.ipn'), $payload)->assertOk();
        $this->assertSame(10, $user->fresh()->loyalty_points);
    }

    public function test_local_payment_page_shows_a_signed_simulation_qr_and_confirms_payment(): void
    {
        config([
            'services.momo.partner_code' => null,
            'services.momo.access_key' => null,
            'services.momo.secret_key' => null,
        ]);
        [$user, $booking] = $this->bookingFixture();

        $response = $this->actingAs($user)
            ->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertSee('hold-countdown')
            ->assertSee('<svg', false);

        preg_match(
            '/<form method="POST" action="([^"]*\\/payments\\/mock\\/[^"]*\\/confirm[^"]*)"/',
            $response->getContent(),
            $matches
        );
        $this->assertNotEmpty($matches[1] ?? null, 'Expected a signed mock-payment confirmation URL in the payment form.');
        $confirmUrl = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);

        $this->post($confirmUrl)
            ->assertRedirect(route('tickets.verify', ['bookingCode' => $booking->booking_code]));

        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('mock_qr', $booking->payment_method);
    }

    public function test_expired_pending_booking_is_cancelled_and_released_by_cleanup_command(): void
    {
        [, $booking] = $this->bookingFixture();
        $booking->update(['hold_expires_at' => now()->subSecond()]);

        $this->artisan('bookings:cancel-expired')->assertSuccessful();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('cancelled', $booking->payment_status);
        $this->assertFalse(BookingSeat::where('showtime_id', $booking->showtime_id)
            ->whereHas('booking', fn ($query) => $query
                ->where('status', 'confirmed')
                ->orWhere(fn ($pending) => $pending->where('status', 'pending')->where('hold_expires_at', '>', now())))
            ->exists());
    }

    private function bookingFixture(): array
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true])->save();
        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = Cinema::create([
            'name' => 'MoMo test cinema '.Str::random(8),
            'address' => 'Test address',
            'city' => 'Hà Nội',
            'is_active' => true,
        ]);
        $room = Room::create([
            'cinema_id' => $cinema->id,
            'room_code' => 'M'.Str::upper(Str::random(10)),
            'name' => 'MoMo test room',
            'format_id' => $format->id,
            'total_seats' => 1,
            'is_active' => true,
        ]);
        $movie = Movie::create([
            'title' => 'MoMo test movie '.Str::random(8),
            'genre' => 'Drama',
            'duration' => 90,
            'status' => 'now_showing',
            'age_rating' => 'P',
            'format_id' => $format->id,
        ]);
        $startsAt = now()->addDay();
        $showtime = Showtime::create([
            'movie_id' => $movie->id,
            'room_id' => $room->id,
            'format_id' => $format->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(90),
            'price' => 80000,
            'status' => 'scheduled',
        ]);
        $seat = Seat::create([
            'room_id' => $room->id,
            'seat_code' => 'A1',
            'row_number' => 1,
            'seat_number' => 1,
            'seat_type' => 'standard',
            'is_active' => true,
        ]);
        $booking = Booking::create([
            'user_id' => $user->id,
            'showtime_id' => $showtime->id,
            'booking_code' => 'YF-'.Str::upper(Str::random(12)),
            'total_amount' => 80000,
            'status' => 'pending',
            'payment_status' => 'pending',
            'hold_expires_at' => now()->addMinutes(15),
            'ticket_status' => 'available',
        ]);
        BookingSeat::create([
            'booking_id' => $booking->id,
            'showtime_id' => $showtime->id,
            'seat_id' => $seat->id,
            'price' => 80000,
        ]);

        return [$user, $booking];
    }

    private function ipnSigningString(array $payload): string
    {
        return implode('&', [
            'accessKey='.$payload['accessKey'],
            'amount='.$payload['amount'],
            'extraData='.$payload['extraData'],
            'message='.$payload['message'],
            'orderId='.$payload['orderId'],
            'orderInfo='.$payload['orderInfo'],
            'orderType='.$payload['orderType'],
            'partnerCode='.$payload['partnerCode'],
            'payType='.$payload['payType'],
            'requestId='.$payload['requestId'],
            'responseTime='.$payload['responseTime'],
            'resultCode='.$payload['resultCode'],
            'transId='.$payload['transId'],
        ]);
    }
}
