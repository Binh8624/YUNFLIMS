<?php

namespace Tests\Feature;

use App\Mail\ShowtimeReminderMail;
use App\Models\Booking;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class UpgradeFeaturesTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['cinema.reminder_hours' => 2]);
    }

    private function paidBooking(int $startsInMinutes, ?\DateTimeInterface $paidAt = null): Booking
    {
        $booking = $this->makeBooking();
        $booking->showtime->update([
            'starts_at' => now()->addMinutes($startsInMinutes),
            'ends_at' => now()->addMinutes($startsInMinutes + 90),
        ]);
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => $paidAt ?? now()->subDay()]);

        return $booking;
    }

    public function test_reminder_is_sent_once_for_paid_bookings_inside_the_window(): void
    {
        $soon = $this->paidBooking(90);
        $later = $this->paidBooking(300);
        $boughtLate = $this->paidBooking(60, now()->subMinutes(5));
        $pending = $this->paidBooking(90);
        $pending->update(['status' => 'pending', 'payment_status' => 'pending']);

        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->artisan('bookings:send-reminders')->assertSuccessful();

        $reminders = EmailLog::where('type', EmailLog::TYPE_SHOWTIME_REMINDER);
        $this->assertSame([$soon->id], (clone $reminders)->pluck('booking_id')->all());
        $this->assertSame(EmailLog::STATUS_SENT, (clone $reminders)->value('status'));
        Mail::assertSent(ShowtimeReminderMail::class, fn (ShowtimeReminderMail $mail) => $mail->hasTo($soon->user->email)
            && str_contains($mail->envelope()->subject, 'Nhắc lịch xem phim'));
        Mail::assertSent(ShowtimeReminderMail::class, 1);
        $this->assertFalse(EmailLog::where('booking_id', $later->id)->exists());
        $this->assertFalse(EmailLog::where('booking_id', $boughtLate->id)->exists());
    }

    public function test_reminder_email_renders_with_qr_and_showtime(): void
    {
        $booking = $this->paidBooking(90);
        $html = (new ShowtimeReminderMail($booking->fresh()))->render();

        $this->assertStringContainsString('Nhắc lịch xem phim', $html);
        $this->assertStringContainsString($booking->showtime->starts_at->format('H:i'), $html);
        $this->assertStringContainsString($booking->booking_code, $html);
    }

    public function test_reminders_can_be_turned_off(): void
    {
        config(['cinema.reminder_hours' => 0]);
        $this->paidBooking(90);

        $this->artisan('bookings:send-reminders')->assertSuccessful();

        $this->assertFalse(EmailLog::where('type', EmailLog::TYPE_SHOWTIME_REMINDER)->exists());
    }

    private function fakeGoogle(string $id, string $email, bool $verified = true): void
    {
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
        $googleUser = (new GoogleUser)
            ->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verified])
            ->map(['id' => $id, 'name' => 'Khách Google', 'email' => $email]);
        $provider = \Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_google_button_is_hidden_until_credentials_are_configured(): void
    {
        config(['services.google.client_id' => null, 'services.google.client_secret' => null]);
        $this->get(route('login'))->assertOk()->assertDontSee('Đăng nhập bằng Google');
        $this->get(route('auth.google'))->assertNotFound();

        config(['services.google.client_id' => 'x', 'services.google.client_secret' => 'y']);
        $this->get(route('login'))->assertSee('Đăng nhập bằng Google');
        $this->get(route('register'))->assertSee('Đăng ký bằng Google');
    }

    public function test_google_creates_a_customer_and_logs_in(): void
    {
        $email = 'google'.uniqid().'@example.com';
        $this->fakeGoogle('g-'.uniqid(), $email);

        $this->get(route('auth.google.callback', ['code' => 'abc']))->assertRedirect(route('home'));

        $user = User::where('email', $email)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('customer', $user->role);
        $this->assertNotNull($user->google_id);
    }

    public function test_google_links_an_existing_customer_account(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $customer->forceFill(['is_active' => true])->save();
        $this->fakeGoogle('g-cus-'.uniqid(), $customer->email);
        $this->get(route('auth.google.callback', ['code' => 'abc']));
        $this->assertAuthenticatedAs($customer);
        $this->assertNotNull($customer->fresh()->google_id);
    }

    public function test_google_never_logs_into_a_staff_account(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $staff->forceFill(['is_active' => true])->save();
        $this->fakeGoogle('g-staff-'.uniqid(), $staff->email);
        $this->get(route('auth.google.callback', ['code' => 'abc']))
            ->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull($staff->fresh()->google_id);
    }

    public function test_google_refuses_unverified_email_and_locked_accounts(): void
    {
        $this->fakeGoogle('g-unv-'.uniqid(), 'unverified'.uniqid().'@example.com', verified: false);
        $this->get(route('auth.google.callback', ['code' => 'abc']))->assertSessionHasErrors('email');
        $this->assertGuest();

        $locked = User::factory()->create(['role' => 'customer']);
        $locked->forceFill(['is_active' => false])->save();
        $this->fakeGoogle('g-lock-'.uniqid(), $locked->email);
        $this->get(route('auth.google.callback', ['code' => 'abc']))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_dashboard_shows_peak_hours_top_movies_and_room_occupancy(): void
    {
        $booking = $this->paidBooking(24 * 60);
        $booking->update(['paid_at' => now()]);
        $hour = (int) $booking->showtime->starts_at->format('G');
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        $report = new \App\Services\Reports\BusinessReport(now()->startOfDay(), now()->endOfDay(), collect([$booking->showtime->room->cinema_id]));
        $this->assertSame(2, $report->ticketsByHour()->firstWhere('hour', $hour)['tickets']);

        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 'today', 'cinema_id' => $booking->showtime->room->cinema_id]))
            ->assertOk()
            ->assertSee('Giờ đông khách')
            ->assertSee('Cao điểm '.sprintf('%02d:00', $hour).' (2 vé)')
            ->assertSee('Phim bán chạy')
            ->assertSee($booking->showtime->movie->title)
            ->assertSee('Tỷ lệ lấp ghế');
    }

    /** Người không biết lập trình/tiếng Anh vẫn đọc được: không còn từ kỹ thuật tiếng Anh trên các trang chính. */
    public function test_main_pages_show_no_english_technical_words(): void
    {
        $booking = $this->paidBooking(24 * 60);
        $booking->update(['payment_method' => 'mock_test']);
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();
        $banned = '/\b(pending|Pending|booking|Booking|Dashboard|Showing|results|Scheduler|job|Worker|payment|Mock test|mock_test|ADMIN PRO|STAFF|Super Admin|now_showing|Now showing|All rights reserved|CINEMA|Cinema|HELP CENTER|CONTACT US|CAREERS|Backend|Frontend|Top 5|transaction|snapshot|API|Poster|Trailer|Silver|Gold|Platinum|local\/testing|Barcode)\b/';

        $pages = [
            [$booking->user, route('bookings.show', $booking)],
            [$booking->user, route('movies.show', $booking->showtime->movie)],
            [$admin, route('admin.dashboard')],
            [$admin, route('admin.bookings.index')],
            [$admin, route('admin.users.index')],
            [$admin, route('admin.activity-logs.index')],
            [$admin, route('staff.dashboard')],
            [$admin, route('staff.scanner')],
            [$admin, route('admin.pricing.index')],
            [$admin, route('admin.movies.index')],
            [$admin, route('admin.movies.create')],
            [$admin, route('admin.showtimes.auto')],
            [$booking->user, route('membership.index')],
            [$booking->user, route('home')],
            [$booking->user, route('pages.support')],
            [$booking->user, route('pages.careers')],
            [$booking->user, route('pages.contact')],
        ];
        foreach ($pages as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $text = strip_tags(preg_replace('#<(script|style|svg|code)\b.*?</\1>#is', ' ', $html));
            $this->assertDoesNotMatchRegularExpression($banned, $text, $url);
        }
    }

    public function test_error_messages_are_plain_vietnamese(): void
    {
        // Trang lỗi khi tải lại một đường dẫn chỉ dùng cho nút bấm.
        $this->get('/logout')->assertStatus(405)->assertSee('Không mở được trang này')->assertDontSee('Method Not Allowed');

        // Lỗi trả về cho các nút chạy ngầm (chọn ghế, bán vé).
        $this->getJson('/logout')->assertStatus(405)->assertJson(['message' => 'Thao tác không hợp lệ. Hãy tải lại trang rồi thử lại.']);
        $this->getJson(route('membership.index'))->assertStatus(401)->assertJson(['message' => 'Bạn cần đăng nhập để tiếp tục.']);

        // Ngày "today/now" trong thông báo kiểm tra dữ liệu.
        $errors = \Illuminate\Support\Facades\Validator::make(
            ['date' => '2000-01-01', 'from' => '2026-02-01', 'to' => '2026-01-01'],
            ['date' => 'after_or_equal:today', 'to' => 'after_or_equal:from']
        )->errors();
        $this->assertSame('Ngày không được sớm hơn hôm nay.', $errors->first('date'));
        $this->assertSame('Đến ngày không được sớm hơn từ ngày.', $errors->first('to'));
    }

    public function test_food_order_email_and_member_tiers_use_vietnamese_labels(): void
    {
        $this->assertSame('Thanh toán cùng đơn vé', \App\Mail\BookingConfirmedMail::paymentLabel('booking'));
        $this->assertSame(['Thành viên mới', 'Bạc', 'Vàng', 'Bạch kim'], array_values(User::memberTierOptions()));

        $log = new EmailLog(['error' => 'Connection could not be established with host "smtp.gmail.com:587"']);
        $this->assertStringStartsWith('Không kết nối được tới máy chủ gửi email', $log->friendlyError());
    }
}
