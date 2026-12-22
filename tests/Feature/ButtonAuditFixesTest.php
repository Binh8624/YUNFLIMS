<?php

namespace Tests\Feature;

use App\Models\Format;
use App\Models\Movie;
use App\Models\PricingRule;
use App\Models\User;
use App\Services\TicketPriceCalculator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Đợt kiểm thử từng nút và ô tích (22/12/2026): ô nào có mặt thì phải có tác dụng thấy được.
 */
class ButtonAuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'role' => $role])->save();

        return $user;
    }

    /** Ô "Suất chiếu đặc biệt": có sẵn phụ thu (bật/tắt và sửa được ở trang Giá vé), trang tạo suất nói rõ tác dụng. */
    public function test_special_showtime_checkbox_changes_the_price_and_explains_itself(): void
    {
        $special = PricingRule::where('preset', PricingRule::PRESET_SPECIAL)->first();
        $this->assertNotNull($special, 'Bản cài mới phải có sẵn phụ thu suất đặc biệt.');
        PricingRule::whereKeyNot($special->id)->update(['is_active' => false]);
        $special->update(['is_active' => true, 'adjustment_type' => 'increase_percent', 'amount' => 50]);

        $formatId = Format::where('slug', '2d')->value('id');
        $calculator = app(TicketPriceCalculator::class);
        $base = $calculator->basePrices()['price'];
        $monday = Carbon::now(config('app.timezone'))->next(Carbon::MONDAY)->addWeek()->setTime(18, 0);
        $this->assertEquals($base, $calculator->estimateForSlot($monday, $formatId)['standard']);
        $this->assertEquals($base * 1.5, $calculator->estimateForSlot($monday, $formatId, true)['standard']);

        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin)->get(route('admin.showtimes.create'))->assertOk()
            ->assertSee('data-special-hint', false)->assertSee('tăng 50%');

        // Admin đổi mức ở trang Giá vé, rồi tắt: trang tạo suất nói giá không đổi.
        $this->actingAs($admin)->post(route('admin.pricing.surcharges'), ['surcharges' => [
            'weekend' => ['is_active' => 0, 'adjustment_type' => 'increase_fixed', 'amount' => 10000],
            'holiday' => ['is_active' => 0, 'adjustment_type' => 'increase_fixed', 'amount' => 20000],
            'special' => ['is_active' => 1, 'adjustment_type' => 'increase_fixed', 'amount' => 30000],
        ]])->assertSessionHasNoErrors();
        $this->assertEquals($base + 30000, $calculator->estimateForSlot($monday, $formatId, true)['standard']);
        $this->assertSame(1, PricingRule::where('preset', PricingRule::PRESET_SPECIAL)->count());

        $this->actingAs($admin)->post(route('admin.pricing.surcharges'), ['surcharges' => [
            'weekend' => ['is_active' => 0, 'adjustment_type' => 'increase_fixed', 'amount' => 10000],
            'holiday' => ['is_active' => 0, 'adjustment_type' => 'increase_fixed', 'amount' => 20000],
            'special' => ['is_active' => 0, 'adjustment_type' => 'increase_fixed', 'amount' => 30000],
        ]])->assertSessionHasNoErrors();
        $this->assertEquals($base, $calculator->estimateForSlot($monday, $formatId, true)['standard']);
        $this->actingAs($admin)->get(route('admin.showtimes.create'))->assertOk()
            ->assertSee('Phụ thu suất đặc biệt đang tắt');
        $this->actingAs($admin)->get(route('admin.pricing.index'))->assertOk()
            ->assertSee('data-surcharge="special"', false);
    }

    /** Ô "phim nổi bật": phim được tích luôn lên đầu ảnh lớn trang chủ, kể cả phim sắp chiếu chưa ai đặt. */
    public function test_featured_movie_always_leads_the_home_banner(): void
    {
        Movie::query()->update(['is_featured' => false]);
        $movie = Movie::create([
            'title' => 'Phim nổi bật thử nghiệm', 'genre' => 'Drama', 'duration' => 100, 'age_rating' => 'P',
            'age_rating_verified' => true, 'status' => 'coming_soon', 'release_date' => now()->addWeek()->toDateString(),
            'poster' => 'https://example.com/p.jpg', 'banner_image' => 'https://example.com/ngang.jpg', 'is_featured' => true, 'is_dubbed' => true,
        ]);

        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertNotFalse($pos = strpos($html, 'Phim nổi bật thử nghiệm'));
        $this->assertStringContainsString('Có lồng tiếng', $html);
    }

    /** Bấm "Tạo đơn" nhiều lần cùng lúc chỉ tạo một đơn đồ ăn. */
    public function test_repeated_food_order_submit_reuses_the_same_order(): void
    {
        $customer = $this->user(User::ROLE_CUSTOMER);
        $product = \App\Models\ConcessionProduct::create(['name' => 'Nước suối thử', 'category' => 'drink', 'price' => 15000, 'is_active' => true]);
        $cinemaId = \App\Models\Cinema::create(['name' => 'Rạp thử đồ ăn', 'address' => 'x', 'city' => 'Hà Nội', 'is_active' => true])->id;

        $first = $this->actingAs($customer)->post(route('concession-orders.store'), ['cinema_id' => $cinemaId, 'items' => [$product->id => 2]]);
        $first->assertSessionHasNoErrors();
        $second = $this->actingAs($customer)->post(route('concession-orders.store'), ['cinema_id' => $cinemaId, 'items' => [$product->id => 2]]);
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $this->assertSame(1, \App\Models\ConcessionOrder::where('user_id', $customer->id)->count());

        // Chọn món khác là đơn mới.
        $this->actingAs($customer)->post(route('concession-orders.store'), ['cinema_id' => $cinemaId, 'items' => [$product->id => 3]]);
        $this->assertSame(2, \App\Models\ConcessionOrder::where('user_id', $customer->id)->count());
    }
}
