<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Hồi quy cho các lỗi tìm thấy trong đợt kiểm thử QA (YUNFLIMS_QA_AUDIT_REPORT.md).
 */
class QaAuditRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private function staff(string $role): User
    {
        $user = User::factory()->create([
            'email' => Str::random(12).'@qa.test',
            'role' => $role,
        ]);
        $user->forceFill(['is_active' => true])->save();

        return $user;
    }

    public function test_every_throttled_route_uses_its_own_rate_limit_bucket(): void
    {
        // Không có tiền tố, mọi route throttle:N,M dùng chung một bộ đếm theo user/IP,
        // nên polling sơ đồ ghế làm route thanh toán trả 429.
        $prefixes = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'throttle:')) {
                    continue;
                }
                $parts = explode(',', Str::after($middleware, 'throttle:'));
                if (count($parts) === 1) {
                    // Limiter có tên (RateLimiter::for) tự có khóa riêng.
                    $prefixes[] = 'named:'.$parts[0];

                    continue;
                }
                $this->assertCount(3, $parts, "Route {$route->uri()} cần tiền tố riêng cho throttle.");
                $prefixes[] = $parts[2];
            }
        }

        $this->assertNotEmpty($prefixes);
        $this->assertSame(count($prefixes), count(array_unique($prefixes)), 'Tiền tố throttle bị trùng giữa các route.');
    }

    public function test_seat_polling_does_not_consume_the_limit_of_other_routes(): void
    {
        $customer = $this->staff('customer');
        $this->actingAs($customer);

        // Polling ghế nhiều lần (giới hạn riêng 30/phút) ...
        for ($i = 0; $i < 8; $i++) {
            $this->getJson('/showtimes/999999/seats/status');
        }

        // ... không được làm route đổi mật khẩu (giới hạn 5/phút) trả 429.
        $this->put(route('profile.password'), [
            'current_password' => 'wrong-password',
            'password' => 'NewPassword@123',
            'password_confirmation' => 'NewPassword@123',
        ])->assertStatus(302);
    }

    public function test_super_admin_can_open_cinema_room_pricing_format_and_log_pages(): void
    {
        Cinema::query()->firstOrCreate(['name' => 'QA Cinema'], ['city' => 'Hà Nội', 'address' => '1 QA', 'is_active' => true]);
        $admin = $this->staff('super_admin');

        foreach (['admin.cinemas.index', 'admin.rooms.index', 'admin.rooms.create', 'admin.pricing.index', 'admin.formats.index', 'admin.activity-logs.index'] as $name) {
            $this->actingAs($admin)->get(route($name))->assertOk();
        }
    }

    public function test_content_staff_manages_formats_but_not_pricing_or_audit_logs(): void
    {
        $content = $this->staff('content_staff');

        $this->actingAs($content)->get(route('admin.pricing.index'))->assertForbidden();
        $this->actingAs($content)->get(route('admin.promotions.index'))->assertForbidden();
        $this->actingAs($content)->post(route('admin.pricing.base-prices'), ['standard' => 1, 'vip' => 1, 'couple' => 1])->assertForbidden();
        $this->actingAs($content)->get(route('admin.formats.index'))->assertOk();
        $this->actingAs($content)->get(route('admin.activity-logs.index'))->assertForbidden();
    }

    public function test_branch_manager_cannot_open_audit_logs(): void
    {
        $this->actingAs($this->staff('branch_manager'))
            ->get(route('admin.activity-logs.index'))
            ->assertForbidden();
    }
}
