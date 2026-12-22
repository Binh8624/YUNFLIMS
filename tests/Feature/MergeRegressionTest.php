<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\Format;
use App\Models\Payment;
use App\Models\Seat;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Các lỗi phát sinh sau lần merge a956e06, giữ lại để không tái diễn.
 */
class MergeRegressionTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function customer(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true])->save();

        return $user;
    }

    public function test_seat_from_an_expired_hold_can_be_booked_again(): void
    {
        $expired = $this->makeBooking();
        $expired->update(['hold_expires_at' => now()->subMinute()]);
        $seatIds = $expired->bookingSeats()->pluck('seat_id')->all();

        $this->assertSame(1, Booking::releaseExpiredHolds());
        $this->assertSame(0, $expired->bookingSeats()->whereNull('released_at')->count());

        $this->actingAs($this->customer())
            ->post(route('bookings.store', $expired->showtime), ['seats' => $seatIds])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(2, BookingSeat::where('showtime_id', $expired->showtime_id)
            ->whereIn('seat_id', $seatIds)
            ->whereNull('released_at')
            ->count());
    }

    public function test_seat_from_a_cancelled_booking_can_be_booked_again(): void
    {
        $booking = $this->makeBooking();
        $seatIds = $booking->bookingSeats()->pluck('seat_id')->all();

        $this->actingAs($booking->user)->post(route('bookings.cancel', $booking))->assertSessionHasNoErrors();

        $this->actingAs($this->customer())
            ->post(route('bookings.store', $booking->showtime), ['seats' => $seatIds])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_customer_can_book_a_showtime_in_a_secondary_movie_format(): void
    {
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        $twoD = Format::where('slug', '2d')->firstOrFail();
        $imax = Format::where('slug', 'imax')->firstOrFail();

        // Phim và phòng có định dạng chính 2D nhưng cũng hỗ trợ IMAX (bảng pivot).
        $showtime->movie->update(['format_id' => $twoD->id]);
        $showtime->movie->formats()->syncWithoutDetaching([$imax->id]);
        $showtime->room->update(['format_id' => $twoD->id]);
        $showtime->room->formats()->syncWithoutDetaching([$imax->id]);
        $showtime->update(['format_id' => $imax->id]);

        $freeSeat = Seat::where('room_id', $showtime->room_id)->where('seat_number', 3)->firstOrFail();
        $customer = $this->customer();

        $this->actingAs($customer)->get(route('bookings.seats', $showtime))->assertOk();
        $this->actingAs($customer)
            ->post(route('bookings.store', $showtime), ['seats' => [$freeSeat->id, $freeSeat->id + 1]])
            ->assertSessionHasNoErrors();
        $this->get(route('showtimes.index'))->assertSee($showtime->movie->title);
    }

    public function test_gateway_payment_amount_includes_pending_concessions(): void
    {
        $booking = $this->makeBooking();
        ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $booking->user_id,
            'booking_id' => $booking->id,
            'total_amount' => 45000,
            'status' => 'pending',
            'fulfillment_status' => 'pending',
        ]);

        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');

        $this->assertSame('205000.00', $payment->amount);
    }

    public function test_concessions_cannot_change_while_a_gateway_payment_is_pending(): void
    {
        $booking = $this->makeBooking();
        app(PaymentService::class)->initiate($booking, 'mock', 'mock');

        $this->actingAs($booking->user)
            ->post(route('bookings.concessions.store', $booking), ['items' => []])
            ->assertSessionHasErrors('items');
    }

    public function test_customer_can_start_a_gateway_payment_from_the_payment_page(): void
    {
        $booking = $this->makeBooking();

        // Khách hàng không thấy cổng mô phỏng.
        $this->actingAs($booking->user)
            ->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertDontSee('mô phỏng');
        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'mock', 'method' => 'mock'])
            ->assertSessionHasErrors('gateway');

        // Nhân viên thử hệ thống thì thấy và dùng được.
        $booking->user->forceFill(['role' => \App\Models\User::ROLE_TICKET_SELLER])->save();
        $this->actingAs($booking->user)
            ->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertSee('name="gateway"', false);

        $this->actingAs($booking->user)
            ->post(route('bookings.payment.process', $booking), ['gateway' => 'mock', 'method' => 'mock'])
            ->assertRedirect();

        $payment = Payment::where('booking_id', $booking->id)->firstOrFail();
        $this->actingAs($booking->user)
            ->get(route('payment.mock.checkout', $payment))
            ->assertOk();
    }

    public function test_registration_and_profile_store_the_phone_number(): void
    {
        $email = 'phone-'.Str::lower(Str::random(8)).'@example.test';

        $this->post(route('register.store'), [
            'name' => 'Khách có số',
            'email' => $email,
            'phone' => '0912 345 678',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', $email)->firstOrFail();
        $this->assertSame('0912 345 678', $user->phone);
        $this->assertNull($user->email_verified_at);

        $this->actingAs($user)
            ->put(route('profile.update'), ['name' => $user->name, 'email' => $email, 'phone' => '0987654321'])
            ->assertSessionHasNoErrors();
        $this->assertSame('0987654321', $user->fresh()->phone);
    }

    public function test_super_admin_can_create_a_branch_staff_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();
        $cinema = Cinema::create([
            'name' => 'Staff cinema '.Str::random(6),
            'address' => 'Test',
            'city' => 'Hà Nội',
            'is_active' => true,
        ]);
        $email = 'seller-'.Str::lower(Str::random(8)).'@example.test';

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Nhân viên bán vé',
                'email' => $email,
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'role' => User::ROLE_TICKET_SELLER,
                'cinema_id' => $cinema->id,
            ])
            ->assertSessionHasNoErrors();

        $seller = User::where('email', $email)->firstOrFail();
        $this->assertSame(User::ROLE_TICKET_SELLER, $seller->role);
        $this->assertTrue($seller->canAccessCinema($cinema->id));
    }

    public function test_every_named_route_used_by_the_app_exists(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('resources/views')));
        $sources = [];
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $sources[] = file_get_contents($file->getPathname());
            }
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $sources[] = file_get_contents($file->getPathname());
            }
        }

        preg_match_all("/route\\(\\s*'([^']+)'/", implode("\n", $sources), $matches);
        $missing = array_values(array_filter(
            array_unique($matches[1]),
            fn (string $name) => ! Route::has($name)
        ));

        $this->assertSame([], $missing, 'Các route được gọi nhưng chưa khai báo: '.implode(', ', $missing));
    }
}
