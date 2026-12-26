<?php

namespace Tests\Feature;

use App\Models\ConcessionProduct;
use App\Models\PricingBasePrice;
use App\Models\PricingRule;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Lỗi tìm thấy khi bấm từng nút trên mọi trang (27/12/2026). */
class ButtonPressFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => 'admin'])->save();

        return $admin;
    }

    private function input(string $html, string $xpath): DOMElement
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8">'.$html);
        $node = (new DOMXPath($document))->query($xpath)->item(0);
        $this->assertInstanceOf(DOMElement::class, $node, $xpath);

        return $node;
    }

    /** Đúng cách trình duyệt kiểm tra: (giá trị - min) phải chia hết cho step, nếu không thì chặn nút lưu. */
    private function assertBrowserAccepts(DOMElement $input, float $value): void
    {
        $this->assertGreaterThanOrEqual((float) $input->getAttribute('min'), $value);
        if ($input->getAttribute('max') !== '') {
            $this->assertLessThanOrEqual((float) $input->getAttribute('max'), $value);
        }
        if ($input->getAttribute('step') !== 'any') {
            $step = (float) ($input->getAttribute('step') ?: 1);
            $this->assertEqualsWithDelta(0, fmod($value - (float) $input->getAttribute('min'), $step), 0.0001);
        }
    }

    public function test_base_prices_can_be_saved_without_changing_anything(): void
    {
        foreach (['standard' => 80000, 'vip' => 100000, 'couple' => 160000] as $type => $amount) {
            PricingBasePrice::updateOrCreate(['seat_type' => $type], ['amount' => $amount]);
        }
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get(route('admin.pricing.index'))->assertOk()->getContent();

        $payload = [];
        foreach (['standard', 'vip', 'couple'] as $type) {
            $input = $this->input($html, "//input[@id='base-price-$type']");
            $this->assertBrowserAccepts($input, (float) $input->getAttribute('value'));
            $this->assertBrowserAccepts($input, 85500);
            $payload[$type] = $input->getAttribute('value');
        }

        $this->actingAs($admin)->post(route('admin.pricing.base-prices'), $payload)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_product_can_be_saved_without_changing_the_price(): void
    {
        $product = ConcessionProduct::query()->create([
            'name' => 'Bắp thử nút', 'price' => 55000, 'is_active' => true, 'category' => 'combo',
        ]);
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get(route('admin.concession-products.edit', $product))->assertOk()->getContent();
        $input = $this->input($html, "//input[@id='product-price']");

        $this->assertSame('55000', $input->getAttribute('value'));
        $this->assertBrowserAccepts($input, 55000);
    }

    public function test_percent_rule_amounts_are_accepted_by_the_browser(): void
    {
        $rule = PricingRule::query()->create([
            'name' => 'Giảm 15% thử nút', 'amount_type' => 'surcharge', 'adjustment_type' => 'decrease_percent', 'amount' => 15, 'priority' => 1, 'is_active' => true,
        ]);
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get(route('admin.pricing.index'))->assertOk()->getContent();
        $create = $this->input($html, "//input[@name='amount' and @step]");
        $this->assertBrowserAccepts($create, 15);

        $fields = view('admin.pricing._rule-fields', ['rule' => $rule, 'formats' => collect()])->render();
        $edit = $this->input($fields, "//input[@name='amount']");
        $this->assertSame('15', $edit->getAttribute('value'));
        $this->assertBrowserAccepts($edit, 15);
    }

    public function test_auto_schedule_errors_are_plain_vietnamese(): void
    {
        $this->actingAs($this->admin())->from(route('admin.showtimes.auto'))
            ->post(route('admin.showtimes.auto.preview'), [])
            ->assertSessionHasErrors([
                'times' => 'Vui lòng chọn ít nhất một giờ chiếu.',
                'room_ids' => 'Vui lòng chọn ít nhất một phòng chiếu.',
            ]);
    }
}
