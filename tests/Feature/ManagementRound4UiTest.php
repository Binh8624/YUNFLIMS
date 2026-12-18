<?php

namespace Tests\Feature;

use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Đợt nâng cấp giao diện 4: biểu đồ nhỏ 7 ngày, trang "Hôm nay tại rạp" của nhân viên.
 */
class ManagementRound4UiTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function staff(string $role, ?int $cinemaId = null): User
    {
        $user = User::factory()->create(['role' => $role, 'email' => Str::random(10).'@ui4.test']);
        $user->forceFill(['is_active' => true])->save();
        if ($cinemaId) {
            $user->cinemas()->sync([$cinemaId]);
        }

        return $user;
    }

    public function test_dashboard_tiles_have_seven_day_mini_charts(): void
    {
        $response = $this->actingAs($this->staff(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('7 ngày gần nhất');

        $this->assertSame(4, substr_count($response->getContent(), '<figure class="ys-sparkline'));
        $this->assertCount(7, $response->viewData('sparklines')['labels']);
        $this->assertCount(7, $response->viewData('sparklines')['tickets']);
    }

    public function test_staff_today_page_lists_upcoming_showtimes_with_free_seats(): void
    {
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        $showtime->forceFill(['starts_at' => now()->addMinutes(30)->min(today()->endOfDay())])->save();
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $showtime->room->cinema_id);

        $this->actingAs($seller)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Suất sắp chiếu')
            ->assertSee($showtime->movie->title)
            ->assertSee('ghế trống')
            ->assertSee('aria-label="Việc cần làm"', false);
    }

    public function test_staff_today_page_reminds_to_open_shift(): void
    {
        $booking = $this->makeBooking();
        $cinemaId = $booking->showtime->room->cinema_id;
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);

        $this->actingAs($seller)->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Bạn chưa mở ca');

        StaffShift::create([
            'user_id' => $seller->id,
            'cinema_id' => $cinemaId,
            'opened_at' => now()->subHour(),
            'opening_cash' => 500000,
        ]);

        $this->actingAs($seller)->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Bạn đang trong ca từ');
    }
}
