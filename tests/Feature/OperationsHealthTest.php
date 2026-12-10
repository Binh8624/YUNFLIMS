<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\User;
use App\Support\CatalogCache;
use App\Support\SystemHealth;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsHealthTest extends TestCase
{
    use DatabaseTransactions;

    public function test_scheduler_heartbeat_is_recorded_by_reconcile_and_reported(): void
    {
        Cache::forget(SystemHealth::HEARTBEAT_RECONCILE);
        $check = collect(app(SystemHealth::class)->checks())->firstWhere('key', 'scheduler');
        $this->assertSame('fail', $check['status']);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $check = collect(app(SystemHealth::class)->checks())->firstWhere('key', 'scheduler');
        $this->assertSame('ok', $check['status']);
    }

    public function test_db_backup_writes_a_restorable_gzip_dump_and_rotates(): void
    {
        $dir = sys_get_temp_dir().'/yf-backup-'.Str::random(6);
        config(['backup.path' => $dir]);

        $this->artisan('db:backup', ['--keep' => 1])->assertSuccessful();
        sleep(1);
        $this->artisan('db:backup', ['--keep' => 1])->assertSuccessful();

        $files = File::files($dir);
        $this->assertCount(1, $files, 'Chỉ giữ số bản theo --keep');
        $sql = gzdecode(file_get_contents($files[0]->getPathname()));
        $this->assertStringContainsString('CREATE TABLE `bookings`', $sql);
        $this->assertStringContainsString('CREATE TABLE `staff_shifts`', $sql);
        $this->assertSame('ok', collect(app(SystemHealth::class)->checks())->firstWhere('key', 'backup')['status']);

        File::deleteDirectory($dir);
    }

    public function test_catalog_cache_is_invalidated_when_a_cinema_changes(): void
    {
        $calls = 0;
        $read = function () use (&$calls) {
            return CatalogCache::remember('test-key', function () use (&$calls) {
                $calls++;

                return $calls;
            });
        };
        $this->assertSame(1, $read());
        $this->assertSame(1, $read());

        Cinema::create(['name' => 'Cache cinema '.Str::random(5), 'address' => 'x', 'city' => 'Huế', 'is_active' => true]);

        $this->assertSame(2, $read());
    }

    public function test_health_panel_is_only_for_super_admin(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Tình trạng hệ thống');

        $cinema = Cinema::create(['name' => 'Health '.Str::random(5), 'address' => 'x', 'city' => 'Huế', 'is_active' => true]);
        $manager = User::factory()->create(['role' => User::ROLE_BRANCH_MANAGER]);
        $manager->forceFill(['is_active' => true])->save();
        $manager->cinemas()->sync([$cinema->id]);
        $this->actingAs($manager)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Tình trạng hệ thống');
    }
}
