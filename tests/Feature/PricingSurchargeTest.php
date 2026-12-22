<?php

namespace Tests\Feature;

use App\Models\Format;
use App\Models\PricingHoliday;
use App\Models\PricingRule;
use App\Models\User;
use App\Services\TicketPriceCalculator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Khung "Phụ thu cuối tuần và ngày lễ" trên trang Quy tắc giá vé. */
class PricingSurchargeTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        return $admin;
    }

    private function save(array $weekend, array $holiday)
    {
        return $this->actingAs($this->admin())->post(route('admin.pricing.surcharges'), [
            'surcharges' => ['weekend' => $weekend, 'holiday' => $holiday],
        ]);
    }

    public function test_weekend_and_holiday_surcharges_are_applied_automatically_without_stacking(): void
    {
        PricingRule::query()->update(['is_active' => false]);
        $this->save(
            ['is_active' => 1, 'adjustment_type' => 'increase_fixed', 'amount' => 10000],
            ['is_active' => 1, 'adjustment_type' => 'increase_fixed', 'amount' => 20000],
        )->assertSessionHasNoErrors();

        $formatId = Format::where('slug', '2d')->value('id');
        $calculator = app(TicketPriceCalculator::class);
        $base = $calculator->basePrices()['price'];

        $nextMonday = Carbon::now(config('app.timezone'))->next(Carbon::MONDAY)->addWeek()->setTime(18, 0);
        $saturday = $nextMonday->copy()->next(Carbon::SATURDAY)->setTime(18, 0);
        $holidaySaturday = $saturday->copy()->addWeek();
        PricingHoliday::create(['name' => 'Ngày nghỉ thử', 'holiday_date' => $holidaySaturday->toDateString()]);

        $this->assertEquals($base, $calculator->estimateForSlot($nextMonday, $formatId)['standard']);
        $this->assertEquals($base + 10000, $calculator->estimateForSlot($saturday, $formatId)['standard']);
        $this->assertEquals($base + 10000, $calculator->estimateForSlot($saturday->copy()->addDay(), $formatId)['standard']);
        $this->assertEquals($base + 20000, $calculator->estimateForSlot($holidaySaturday, $formatId)['standard']);

        // Lưu lần hai sửa đúng hai quy tắc, không tạo thêm.
        $this->save(
            ['is_active' => 0, 'adjustment_type' => 'increase_percent', 'amount' => 10],
            ['is_active' => 1, 'adjustment_type' => 'increase_percent', 'amount' => 50],
        )->assertSessionHasNoErrors();
        $this->assertSame(2, PricingRule::whereIn('preset', ['weekend', 'holiday'])->count());
        $this->assertEquals($base, $calculator->estimateForSlot($saturday, $formatId)['standard']);
        $this->assertEquals($base * 1.5, $calculator->estimateForSlot($holidaySaturday, $formatId)['standard']);
    }

    public function test_page_shows_surcharge_box_and_upcoming_holidays(): void
    {
        PricingHoliday::create(['name' => 'Ngày nghỉ của rạp', 'holiday_date' => now(config('app.timezone'))->addDays(5)->toDateString()]);

        $this->actingAs($this->admin())
            ->get(route('admin.pricing.index'))
            ->assertOk()
            ->assertSee('Phụ thu cuối tuần và ngày lễ')
            ->assertSee('Ngày nghỉ của rạp');
    }

    public function test_percent_over_100_is_rejected(): void
    {
        $this->save(
            ['is_active' => 1, 'adjustment_type' => 'increase_percent', 'amount' => 150],
            ['is_active' => 0, 'adjustment_type' => 'increase_fixed', 'amount' => 0],
        )->assertSessionHasErrors('surcharges.weekend.amount');
        $this->assertSame(0, PricingRule::whereIn('preset', ['weekend', 'holiday'])->count());
    }
}
