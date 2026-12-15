<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\ConcessionProduct;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_error_pages_render_in_vietnamese(): void
    {
        $this->get('/khong-ton-tai-'.Str::random(5))->assertNotFound()->assertSee('Không tìm thấy trang');
        $this->assertStringContainsString('Phiên làm việc đã hết hạn', view('errors.419')->render());
        $this->assertStringContainsString('Thao tác quá nhanh', view('errors.429')->render());

        // Trang 500/503 không phụ thuộc layout, Vite hay DB.
        $html = view('errors.500')->render();
        $this->assertStringContainsString('Lỗi hệ thống', $html);
        $this->assertStringNotContainsString('/build/', $html);
        $this->assertStringContainsString('Đang bảo trì', view('errors.503')->render());
    }

    public function test_demo_seeder_creates_role_accounts_without_overwriting_existing_data(): void
    {
        if (! Cinema::query()->exists()) {
            Cinema::create(['name' => 'Demo cinema '.Str::random(4), 'address' => 'x', 'city' => 'Hà Nội', 'is_active' => true]);
        }
        $existing = User::query()->where('email', 'seller@yunflims.test')->first();
        if (! $existing) {
            $existing = User::factory()->create(['email' => 'seller@yunflims.test', 'role' => User::ROLE_TICKET_SELLER, 'password' => Hash::make('KeepMe@123')]);
        }
        $hashBefore = $existing->password;

        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class); // chạy lại không tạo trùng

        foreach (DemoSeeder::ACCOUNTS as $account) {
            $this->assertSame(1, User::where('email', $account['email'])->count());
        }
        $this->assertSame($hashBefore, $existing->fresh()->password, 'Không ghi đè mật khẩu tài khoản có sẵn');
        $manager = User::where('email', 'manager@yunflims.test')->first();
        $this->assertTrue($manager->cinemas()->exists());
        $this->assertSame(1, Promotion::where('code', 'DEMO10')->count());
        $this->assertSame(1, ConcessionProduct::where('name', 'Combo 1 bắp + 1 nước')->count());

        $this->post(route('login'), ['email' => 'customer@yunflims.test', 'password' => 'Demo@12345'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_demo_seeder_refuses_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(\RuntimeException::class);
        (new DemoSeeder)->run();
    }

    public function test_app_doctor_reports_environment(): void
    {
        $this->artisan('app:doctor')->expectsOutputToContain('Kết nối MySQL');
    }

    public function test_admin_sees_member_tier_and_point_history(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $customer->forceFill(['loyalty_points' => 120, 'lifetime_points' => 350])->save();
        \App\Models\LoyaltyPointTransaction::create(['user_id' => $customer->id, 'type' => 'earn', 'points' => 120, 'balance_after' => 120, 'note' => 'Điểm thử nghiệm']);

        $this->actingAs($admin)->get(route('admin.users.show', $customer))
            ->assertOk()
            ->assertSee('Thành viên')
            ->assertSee('Bạc')
            ->assertSee('Điểm thử nghiệm')
            ->assertSee('+120');

        \App\Models\LoyaltyPointTransaction::create(['user_id' => $customer->id, 'type' => 'redeem', 'points' => 300, 'balance_after' => 0, 'note' => 'Đổi quà thử nghiệm']);
        $this->actingAs($admin)->get(route('admin.users.show', $customer))
            ->assertOk()
            ->assertSee('−300')
            ->assertDontSee('+300');
    }

    public function test_admin_can_lock_and_unlock_an_account_and_locked_staff_is_blocked(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();
        $checker = User::factory()->create(['role' => User::ROLE_TICKET_CHECKER]);
        $checker->forceFill(['is_active' => true])->save();

        $this->actingAs($admin)->patch(route('admin.users.active', $checker))->assertSessionHas('success', 'Đã khóa tài khoản.');
        $this->assertFalse($checker->fresh()->is_active);

        $this->actingAs($checker->fresh())->get(route('staff.scanner'))->assertRedirect();
        $this->assertGuest();

        $this->actingAs($admin)->patch(route('admin.users.active', $checker))->assertSessionHas('success', 'Đã mở khóa tài khoản.');
        $this->assertTrue($checker->fresh()->is_active);
    }

    public function test_db_restore_never_writes_into_a_database_that_has_tables(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'yf').'.sql';
        // Nội dung vô hại: kể cả khi lệnh lỡ chạy thì cũng không tạo hay xóa gì.
        file_put_contents($file, "select 1;\n");

        // Database đang chạy (yunflims_test) có bảng nên phải bị từ chối, không chạy mysql.
        $this->artisan('db:restore', ['file' => $file, '--target' => config('database.connections.mysql.database'), '--force' => true])
            ->expectsOutputToContain('không ghi đè dữ liệu')
            ->assertFailed();
        $this->artisan('db:restore', ['file' => $file, '--target' => 'x;drop', '--force' => true])->assertFailed();
        $this->artisan('db:restore', ['file' => $file.'.missing', '--force' => true])->assertFailed();

        @unlink($file);
    }

    public function test_missing_table_outside_production_tells_how_to_migrate(): void
    {
        \Illuminate\Support\Facades\Route::get('/__qa/missing-table', fn () => \Illuminate\Support\Facades\DB::table('table_that_does_not_exist')->count());

        $this->get('/__qa/missing-table')
            ->assertStatus(500)
            ->assertSee('Dữ liệu chưa được cập nhật theo phiên bản mới')
            ->assertSee('php artisan migrate');
    }
}
