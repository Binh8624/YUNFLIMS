<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Giao diện khu quản lý (đợt nâng cấp 3): lối tắt bảng điều khiển, màn bán vé tại quầy, màn soát vé.
 */
class ManagementUiTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function staff(string $role, ?int $cinemaId = null): User
    {
        $user = User::factory()->create(['role' => $role, 'email' => Str::random(10).'@ui.test']);
        $user->forceFill(['is_active' => true])->save();
        if ($cinemaId) {
            $user->cinemas()->sync([$cinemaId]);
        }

        return $user;
    }

    public function test_dashboard_shows_quick_actions_for_admin(): void
    {
        $this->actingAs($this->staff(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Lối tắt"', false)
            ->assertSee(route('staff.pos.index'), false)
            ->assertSee(route('staff.scanner'), false)
            ->assertSee('admin-stat-card', false);
    }

    public function test_pos_lists_showtimes_as_big_buttons_and_seats_by_row(): void
    {
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $showtime->room->cinema_id);

        $this->actingAs($seller)
            ->get(route('staff.pos.index', [
                'cinema_id' => $showtime->room->cinema_id,
                'date' => $showtime->starts_at->toDateString(),
                'showtime_id' => $showtime->id,
            ]))
            ->assertOk()
            ->assertSee('class="pos-showtime active"', false)
            ->assertSee('name="showtime_id" value="'.$showtime->id.'"', false)
            ->assertSee('class="pos-seat-row"', false)
            ->assertSee('Phím tắt');
    }

    public function test_scanner_has_full_screen_result_and_sound_switch(): void
    {
        $this->actingAs($this->staff(User::ROLE_TICKET_CHECKER))
            ->get(route('staff.scanner'))
            ->assertOk()
            ->assertSee('id="scan-flash"', false)
            ->assertSee('Tiếng báo')
            ->assertSee('Lượt soát gần đây');
    }
}
