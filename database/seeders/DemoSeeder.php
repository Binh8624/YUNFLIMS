<?php

namespace Database\Seeders;

use App\Models\Cinema;
use App\Models\ConcessionProduct;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Dữ liệu trình diễn: tài khoản theo vai trò, sản phẩm bắp nước, voucher mẫu.
 *
 * - Chỉ chạy ở local/testing; từ chối production.
 * - Không ghi đè: tài khoản/sản phẩm/voucher đã tồn tại thì giữ nguyên (kể cả mật khẩu).
 * - Mật khẩu demo lấy từ DEMO_PASSWORD trong .env, mặc định "Demo@12345" (CHỈ dùng cho dữ liệu thử).
 *
 * Chạy: php artisan db:seed --class="Database\Seeders\DemoSeeder"
 * (cần chạy CinemaSeeder trước để có rạp và phòng).
 */
class DemoSeeder extends Seeder
{
    public const ACCOUNTS = [
        ['email' => 'admin@yunflims.test', 'name' => 'Demo Super Admin', 'role' => User::ROLE_SUPER_ADMIN],
        ['email' => 'manager@yunflims.test', 'name' => 'Demo Quản lý chi nhánh', 'role' => User::ROLE_BRANCH_MANAGER],
        ['email' => 'seller@yunflims.test', 'name' => 'Demo Bán vé', 'role' => User::ROLE_TICKET_SELLER],
        ['email' => 'checker@yunflims.test', 'name' => 'Demo Soát vé', 'role' => User::ROLE_TICKET_CHECKER],
        ['email' => 'content@yunflims.test', 'name' => 'Demo Nội dung', 'role' => User::ROLE_CONTENT_STAFF],
        ['email' => 'customer@yunflims.test', 'name' => 'Demo Khách hàng', 'role' => User::ROLE_CUSTOMER],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Demo seeding is disabled in production.');
        }

        $cinema = Cinema::query()->orderBy('id')->first();
        if (! $cinema) {
            throw new \RuntimeException('Chưa có rạp. Chạy CinemaSeeder trước.');
        }
        $password = (string) (env('DEMO_PASSWORD') ?: 'Demo@12345');

        foreach (self::ACCOUNTS as $account) {
            $user = User::query()->where('email', $account['email'])->first();
            if (! $user) {
                $user = new User(['name' => $account['name'], 'email' => $account['email']]);
                $user->forceFill([
                    'password' => Hash::make($password),
                    'role' => $account['role'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])->save();
                $this->command?->info("Tạo tài khoản {$account['email']} ({$account['role']})");
            }
            if (! in_array($account['role'], [User::ROLE_CUSTOMER, User::ROLE_SUPER_ADMIN], true)) {
                $user->cinemas()->syncWithoutDetaching([$cinema->id]);
            }
        }

        foreach ([
            ['Bắp rang bơ', 'food', 55000, 'Bắp rang bơ cỡ lớn'],
            ['Coca-Cola 32oz', 'drink', 35000, 'Nước ngọt có ga'],
            ['Combo 1 bắp + 1 nước', 'combo', 79000, 'Tiết kiệm hơn mua lẻ'],
            ['Combo đôi 1 bắp + 2 nước', 'combo', 109000, 'Dành cho 2 người'],
        ] as [$name, $category, $price, $description]) {
            ConcessionProduct::firstOrCreate(['name' => $name], [
                'category' => $category,
                'price' => $price,
                'description' => $description,
                'is_active' => true,
            ]);
        }

        Promotion::firstOrCreate(['code' => 'DEMO10'], [
            'name' => 'Demo giảm 10% (tối đa 30.000đ)',
            'discount_type' => Promotion::TYPE_PERCENTAGE,
            'discount_value' => 10,
            'max_discount_amount' => 30000,
            'min_order_amount' => 0,
            'usage_count' => 0,
            'usage_limit' => 100,
            'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_ALL,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(3),
            'is_active' => true,
        ]);
        Promotion::firstOrCreate(['code' => 'QUAY20K'], [
            'name' => 'Demo giảm 20.000đ tại quầy',
            'discount_type' => Promotion::TYPE_FIXED,
            'discount_value' => 20000,
            'min_order_amount' => 100000,
            'usage_count' => 0,
            'usage_limit' => 100,
            'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_POS,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(3),
            'is_active' => true,
        ]);
    }
}
