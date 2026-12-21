<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Một khu quản lý chung: admin và nhân viên dùng cùng khung, cùng menu bên trái;
 * menu chỉ hiện những mục mà quyền của tài khoản cho phép.
 */
class ManagementLayoutTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'password' => bcrypt('matkhau123')]);
        $user->forceFill(['is_active' => true])->save();
        if (in_array($role, User::BRANCH_ROLES, true)) {
            $cinema = Cinema::query()->first() ?? Cinema::create(['name' => 'Rạp thử', 'address' => 'Hà Nội', 'is_active' => true]);
            $user->cinemas()->sync([$cinema->id]);
        }

        return $user;
    }

    public function test_seller_sees_the_same_frame_with_only_counter_items(): void
    {
        $this->actingAs($this->user(User::ROLE_TICKET_SELLER))
            ->get(route('staff.pos.index'))
            ->assertOk()
            ->assertSee('admin-pro-sidebar', false)
            ->assertSee('NHÂN VIÊN')
            ->assertSee('Bán vé tại quầy')
            ->assertSee(route('staff.shifts.index'), false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee(route('admin.movies.index'), false)
            ->assertDontSee(route('admin.users.index'), false);
    }

    public function test_checker_only_sees_ticket_checking(): void
    {
        $this->actingAs($this->user(User::ROLE_TICKET_CHECKER))
            ->get(route('staff.scanner'))
            ->assertOk()
            ->assertSee(route('staff.scanner'), false)
            ->assertDontSee(route('staff.pos.index'), false)
            ->assertDontSee(route('staff.transfers.index'), false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_admin_stays_in_the_same_frame_on_counter_pages(): void
    {
        $admin = $this->user(User::ROLE_SUPER_ADMIN);

        foreach ([route('admin.dashboard'), route('staff.pos.index'), route('staff.scanner')] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('admin-pro-sidebar', false)
                ->assertSee('QUẢN LÝ')
                ->assertSee('href="'.route('admin.dashboard').'"', false)
                ->assertSee(route('staff.pos.index'), false)
                ->assertSee(route('admin.users.index'), false)
                ->assertDontSee('Khu vực nhân viên');
        }
    }

    public function test_content_staff_only_sees_content_items(): void
    {
        $this->actingAs($this->user(User::ROLE_CONTENT_STAFF))
            ->get(route('admin.movies.index'))
            ->assertOk()
            // Giá vé và mã giảm giá chỉ dành cho admin và quản lý chi nhánh (Binh, 22/12/2026).
            ->assertDontSee(route('admin.promotions.index'), false)
            ->assertDontSee(route('admin.pricing.index'), false)
            ->assertDontSee(route('staff.pos.index'), false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_login_sends_each_role_to_its_home_in_the_same_area(): void
    {
        $cases = [
            User::ROLE_SUPER_ADMIN => 'admin.dashboard',
            User::ROLE_BRANCH_MANAGER => 'admin.dashboard',
            User::ROLE_TICKET_SELLER => 'staff.dashboard',
            User::ROLE_TICKET_CHECKER => 'staff.dashboard',
            User::ROLE_CONTENT_STAFF => 'admin.movies.index',
        ];

        foreach ($cases as $role => $routeName) {
            $user = $this->user($role);
            $this->post(route('login'), ['email' => $user->email, 'password' => 'matkhau123'])
                ->assertRedirect(route($routeName));
            $this->post(route('logout'));
        }
    }

    public function test_customer_menu_has_one_link_to_the_management_area(): void
    {
        $this->actingAs($this->user(User::ROLE_TICKET_SELLER))
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Vào trang quản lý')
            ->assertDontSee('Khu vực nhân viên');
    }
}
