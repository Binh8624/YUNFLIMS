<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Promotion;
use App\Models\Review;
use App\Models\User;
use App\Services\LoyaltyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class UpgradesRound2Test extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function paidBooking(): Booking
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now()]);

        return $booking->fresh();
    }

    private function customer(array $attributes = []): User
    {
        $user = User::factory()->create();
        $user->forceFill(array_merge(['is_active' => true, 'role' => User::ROLE_CUSTOMER], $attributes))->save();

        return $user->fresh();
    }

    // ---- Thêm vào lịch ----

    public function test_customer_downloads_calendar_file_for_own_paid_booking(): void
    {
        $booking = $this->paidBooking();

        $response = $this->actingAs($booking->user)->get(route('bookings.calendar', $booking))->assertOk();
        $ics = $response->getContent();

        $this->assertStringContainsString('text/calendar', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('DTSTART:'.$booking->showtime->starts_at->copy()->utc()->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString('TRIGGER:-PT60M', $ics);
        $this->assertStringContainsString('Xem phim: '.$booking->showtime->movie->title, $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertSee('Thêm vào Google Lịch')
            ->assertSee('Lưu vào lịch điện thoại');
    }

    public function test_calendar_file_is_private_and_only_for_paid_bookings(): void
    {
        $booking = $this->paidBooking();
        $this->actingAs($this->customer())->get(route('bookings.calendar', $booking))->assertForbidden();

        $pending = $this->makeBooking();
        $this->actingAs($pending->user)->get(route('bookings.calendar', $pending))->assertNotFound();
    }

    public function test_confirmation_email_carries_calendar_attachment_and_google_link(): void
    {
        $booking = $this->paidBooking();
        $mail = new BookingConfirmedMail($booking);

        $this->assertCount(1, $mail->attachments());
        $this->assertStringContainsString('calendar.google.com', $mail->render());
        $this->assertStringContainsString('Thêm vào Google Lịch', $mail->render());
    }

    // ---- Thống kê số sao ----

    public function test_movie_page_shows_star_breakdown(): void
    {
        $booking = $this->paidBooking();
        $movie = $booking->showtime->movie;
        foreach ([5, 5, 4, 1] as $rating) {
            Review::create(['movie_id' => $movie->id, 'user_id' => $this->customer()->id, 'rating' => $rating, 'comment' => 'Hay']);
        }

        $this->get(route('movies.show', $movie))
            ->assertOk()
            ->assertSee('Thống kê số sao', false)
            ->assertSee('2 người chấm 5 sao', false)
            ->assertSee('1 người chấm 4 sao', false)
            ->assertSee('0 người chấm 3 sao', false)
            ->assertSee('4 đánh giá');
    }

    public function test_customer_with_partly_scanned_ticket_sees_review_form(): void
    {
        $booking = $this->paidBooking();
        $booking->update(['ticket_status' => 'partial']);

        $this->actingAs($booking->user)->get(route('movies.show', $booking->showtime->movie))
            ->assertOk()
            ->assertSee(route('movies.reviews.store', $booking->showtime->movie), false);
    }

    // ---- Quà sinh nhật ----

    public function test_birth_date_can_be_set_only_once_from_profile(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name, 'email' => $user->email, 'birth_date' => '1999-05-20',
        ])->assertSessionHasNoErrors();
        $this->assertSame('1999-05-20', $user->fresh()->birth_date->toDateString());
        $this->assertNotNull($user->fresh()->birth_date_set_at);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name, 'email' => $user->email, 'birth_date' => '2000-12-01',
        ]);
        $this->assertSame('1999-05-20', $user->fresh()->birth_date->toDateString());

        $this->actingAs($this->customer())->put(route('profile.update'), [
            'name' => 'An', 'email' => 'future-'.uniqid().'@example.com', 'birth_date' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('birth_date');
    }

    public function test_birthday_voucher_is_given_once_in_birthday_month(): void
    {
        Carbon::setTestNow('2026-05-10 10:00:00');
        $user = $this->customer(['birth_date' => '1999-05-20', 'birth_date_set_at' => now()->subDays(60)]);
        $loyalty = app(LoyaltyService::class);

        $voucher = $loyalty->grantBirthdayVoucher($user);
        $this->assertNotNull($voucher);
        $this->assertSame('birthday', $voucher->source);
        $this->assertSame($user->id, $voucher->owner_user_id);
        $this->assertSame('2026-05-31', $voucher->ends_at->toDateString());
        $this->assertNull($loyalty->grantBirthdayVoucher($user));

        $this->actingAs($user)->get(route('membership.index'))->assertOk()->assertSee($voucher->code);
        $this->assertSame(1, Promotion::where('owner_user_id', $user->id)->where('source', 'birthday')->count());

        // Năm sau lại được tặng.
        Carbon::setTestNow('2027-05-02 09:00:00');
        $this->assertNotNull($loyalty->grantBirthdayVoucher($user));
    }

    public function test_no_birthday_voucher_outside_month_recently_set_or_for_staff(): void
    {
        Carbon::setTestNow('2026-05-10 10:00:00');
        $loyalty = app(LoyaltyService::class);

        $otherMonth = $this->customer(['birth_date' => '1999-06-20', 'birth_date_set_at' => now()->subDays(60)]);
        $justSet = $this->customer(['birth_date' => '1999-05-20', 'birth_date_set_at' => now()->subDays(3)]);
        $staff = $this->customer(['birth_date' => '1999-05-20', 'birth_date_set_at' => now()->subDays(60), 'role' => User::ROLE_SUPER_ADMIN]);

        $this->assertNull($loyalty->grantBirthdayVoucher($otherMonth));
        $this->assertNull($loyalty->grantBirthdayVoucher($justSet));
        $this->assertNull($loyalty->grantBirthdayVoucher($staff));

        config(['loyalty.birthday.enabled' => false]);
        $this->assertNull($loyalty->grantBirthdayVoucher($this->customer(['birth_date' => '1999-05-20', 'birth_date_set_at' => now()->subDays(60)])));
    }

    public function test_birthday_voucher_is_given_on_login(): void
    {
        Carbon::setTestNow('2026-05-10 10:00:00');
        $user = $this->customer(['birth_date' => '1999-05-20', 'birth_date_set_at' => now()->subDays(60), 'password' => bcrypt('Secret@123')]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret@123'])->assertRedirect();

        $this->assertTrue(Promotion::where('owner_user_id', $user->id)->where('source', 'birthday')->exists());
    }
}
