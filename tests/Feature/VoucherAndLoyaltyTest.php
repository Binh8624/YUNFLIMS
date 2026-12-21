<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionProduct;
use App\Models\LoyaltyPointTransaction;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\Seat;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class VoucherAndLoyaltyTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function promotion(array $attributes = []): Promotion
    {
        return Promotion::create(array_merge([
            'name' => 'Khuyến mãi thử',
            'code' => 'QA'.Str::upper(Str::random(6)),
            'discount_type' => Promotion::TYPE_PERCENTAGE,
            'discount_value' => 10,
            'min_order_amount' => 0,
            'usage_count' => 0,
            'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_ALL,
            'is_active' => true,
        ], $attributes));
    }

    private function apply(Booking $booking, string $code)
    {
        return $this->actingAs($booking->user)->post(route('bookings.promotion.store', $booking), ['promotion_code' => $code]);
    }

    private function pay(Booking $booking): Payment
    {
        $payment = app(PaymentService::class)->initiate($booking->fresh(), 'mock', 'mock');
        $payload = ['order_ref' => $payment->order_ref, 'transaction_code' => 'MOCK-'.Str::random(6), 'amount' => (string) $payment->amount, 'status' => 'success', 'nonce' => Str::random(6)];
        $payload['signature'] = (new MockGateway)->sign($payload);
        $this->postJson(route('payment.webhook', ['gateway' => 'mock']), $payload)->assertOk();
        $this->postJson(route('payment.webhook', ['gateway' => 'mock']), $payload)->assertOk(); // callback lặp

        return $payment->refresh();
    }

    public function test_percentage_voucher_with_cap_reduces_gateway_amount_and_points(): void
    {
        $booking = $this->makeBooking(); // 160.000đ tiền vé
        $promotion = $this->promotion(['discount_value' => 50, 'max_discount_amount' => 30000]);

        $this->apply($booking, strtolower($promotion->code))->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame('30000.00', $booking->discount_amount);
        $this->assertSame(130000.0, app(PaymentService::class)->payableAmount($booking));
        $this->assertSame(1, $promotion->fresh()->usage_count);

        $payment = $this->pay($booking);
        $this->assertSame('130000.00', $payment->amount);
        $this->assertSame('paid', $booking->fresh()->payment_status);
        // 130.000đ thực trả = 13 điểm, cộng đúng một lần dù callback lặp.
        $this->assertSame(13, $booking->user->fresh()->loyalty_points);
        $this->assertSame(1, LoyaltyPointTransaction::where('booking_id', $booking->id)->count());
        $this->assertSame(1, $promotion->fresh()->usage_count);
    }

    public function test_fixed_voucher_minimum_order_and_usage_limit(): void
    {
        $promotion = $this->promotion(['discount_type' => Promotion::TYPE_FIXED, 'discount_value' => 20000, 'min_order_amount' => 200000]);
        $booking = $this->makeBooking();

        $this->apply($booking, $promotion->code)->assertSessionHasErrors(['promotion_code' => 'Đơn hàng cần tối thiểu 200.000 đ để dùng mã này.']);

        $promotion->update(['min_order_amount' => 100000, 'usage_limit' => 1]);
        $this->apply($booking, $promotion->code)->assertSessionHasNoErrors();
        $this->assertSame('20000.00', $booking->fresh()->discount_amount);

        $other = $this->makeBooking();
        $this->apply($other, $promotion->code)->assertSessionHasErrors(['promotion_code' => 'Mã giảm giá đã hết lượt sử dụng.']);

        // Khách đầu hủy đơn: lượt dùng được trả lại cho người khác.
        $this->actingAs($booking->user)->post(route('bookings.cancel', $booking));
        $this->assertSame(0, $promotion->fresh()->usage_count);
        $this->assertSame(0, PromotionUsage::where('order_id', $booking->id)->count());
        $this->apply($other, $promotion->code)->assertSessionHasNoErrors();
        $this->assertSame(1, $promotion->fresh()->usage_count);
    }

    public function test_expired_hold_returns_voucher_usage(): void
    {
        $promotion = $this->promotion(['usage_limit' => 1]);
        $booking = $this->makeBooking();
        $this->apply($booking, $promotion->code)->assertSessionHasNoErrors();

        $booking->update(['hold_expires_at' => now()->subMinute()]);
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(0, $promotion->fresh()->usage_count);
    }

    public function test_restrictions_channel_owner_movie_dates_inactive_and_per_user(): void
    {
        $booking = $this->makeBooking();
        $cases = [
            [['channel' => Promotion::CHANNEL_POS], 'Mã chỉ dùng tại quầy.'],
            [['owner_user_id' => User::factory()->create()->id], 'Mã giảm giá này thuộc về tài khoản khác.'],
            [['movie_id' => $this->makeBooking()->showtime->movie_id], 'Mã giảm giá không áp dụng cho phim này.'],
            [['ends_at' => now()->subDay()], 'Mã giảm giá đã hết hạn.'],
            [['starts_at' => now()->addDay()], null],
            [['is_active' => false], 'Mã giảm giá đã ngừng áp dụng.'],
            [['min_member_tier' => 'gold'], 'Mã dành cho thành viên hạng Vàng trở lên.'],
        ];
        foreach ($cases as [$attributes, $message]) {
            $promotion = $this->promotion($attributes);
            $response = $this->apply($booking, $promotion->code)->assertSessionHasErrors('promotion_code');
            if ($message) {
                $response->assertSessionHasErrors(['promotion_code' => $message]);
            }
            $this->assertSame('0.00', $booking->fresh()->discount_amount);
        }

        $this->apply($booking, 'KHONGTONTAI')->assertSessionHasErrors(['promotion_code' => 'Mã giảm giá không tồn tại.']);

        // Mỗi khách 1 lượt: đơn thứ hai của cùng khách bị từ chối.
        $perUser = $this->promotion(['per_user_limit' => 1]);
        $this->apply($booking, $perUser->code)->assertSessionHasNoErrors();
        $second = $this->makeBooking();
        $second->update(['user_id' => $booking->user_id]);
        $this->apply($second->fresh(), $perUser->code)->assertSessionHasErrors(['promotion_code' => 'Bạn đã dùng hết lượt của mã giảm giá này.']);
    }

    public function test_customer_cannot_apply_voucher_to_someone_elses_booking(): void
    {
        $booking = $this->makeBooking();
        $promotion = $this->promotion();
        $intruder = User::factory()->create();
        $intruder->forceFill(['is_active' => true])->save();

        $this->actingAs($intruder)->post(route('bookings.promotion.store', $booking), ['promotion_code' => $promotion->code])->assertForbidden();
        $this->assertSame(0, $promotion->fresh()->usage_count);
    }

    public function test_concession_voucher_is_recalculated_and_removed_when_food_is_removed(): void
    {
        $booking = $this->makeBooking();
        $product = ConcessionProduct::create(['name' => 'Combo QA '.Str::random(4), 'category' => 'combo', 'price' => 109000, 'is_active' => true]);
        $promotion = $this->promotion(['applies_to' => 'concession', 'discount_value' => 100, 'max_discount_amount' => 120000]);

        $this->actingAs($booking->user)->post(route('bookings.concessions.store', $booking), ['items' => [$product->id => 1]]);
        $this->apply($booking, $promotion->code)->assertSessionHasNoErrors();
        $this->assertSame('109000.00', $booking->fresh()->discount_amount);
        $this->assertSame(160000.0, app(PaymentService::class)->payableAmount($booking->fresh()));

        $this->actingAs($booking->user)->post(route('bookings.concessions.store', $booking), ['items' => [$product->id => 0]])
            ->assertSessionHas('warning');
        $this->assertNull($booking->fresh()->promotion_id);
        $this->assertSame(0, $promotion->fresh()->usage_count);
    }

    public function test_pos_sale_applies_voucher_and_bad_code_cancels_the_sale(): void
    {
        $existing = $this->makeBooking();
        $showtime = $existing->showtime;
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill(['is_active' => true])->save();
        $seller->cinemas()->sync([$showtime->room->cinema_id]);
        $seatIds = Seat::where('room_id', $showtime->room_id)->whereIn('seat_number', [3, 4])->pluck('id')->all();
        $promotion = $this->promotion(['discount_type' => Promotion::TYPE_FIXED, 'discount_value' => 25000, 'channel' => Promotion::CHANNEL_POS]);
        $this->openShift($seller, (int) $showtime->room->cinema_id);
        $sale = fn (string $code, string $key) => $this->actingAs($seller)->post(route('staff.pos.store'), [
            'cinema_id' => $showtime->room->cinema_id, 'showtime_id' => $showtime->id, 'seat_ids' => $seatIds,
            'customer_name' => 'Khách POS', 'customer_phone' => '0901234567', 'pos_request_key' => $key, 'promotion_code' => $code,
        ]);

        $badKey = (string) Str::uuid();
        $sale('SAIMA123', $badKey)->assertSessionHasErrors('promotion_code');
        $this->assertNull(Booking::where('pos_request_key', $badKey)->first());
        $this->assertSame(0, BookingSeat::whereIn('seat_id', $seatIds)->whereNull('released_at')->where('showtime_id', $showtime->id)->count());

        $key = (string) Str::uuid();
        $sale($promotion->code, $key)->assertSessionHasNoErrors();
        $booking = Booking::where('pos_request_key', $key)->firstOrFail();
        $this->assertSame('25000.00', $booking->discount_amount);
        $this->assertSame(135000.0, $booking->grandTotal());
        $this->assertSame(1, $promotion->fresh()->usage_count);
    }

    public function test_redeem_points_creates_personal_voucher_without_lowering_tier(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'loyalty_points' => 350, 'lifetime_points' => 1200, 'member_tier' => 'gold'])->save();

        $this->actingAs($user)->post(route('membership.redeem'), ['reward' => 'free-combo'])->assertSessionHasErrors('reward');
        $this->actingAs($user)->post(route('membership.redeem'), ['reward' => 'ticket-50k'])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(50, $user->loyalty_points);
        $this->assertSame(1200, $user->lifetime_points);
        $this->assertSame('gold', $user->member_tier);
        $voucher = Promotion::where('owner_user_id', $user->id)->firstOrFail();
        $this->assertSame(1, $voucher->usage_limit);
        $this->assertSame(1, LoyaltyPointTransaction::where('user_id', $user->id)->where('type', 'redeem')->where('promotion_id', $voucher->id)->count());

        $this->actingAs($user)->get(route('membership.index'))->assertOk()->assertSee($voucher->code)->assertSee('Vàng');

        // Voucher cá nhân dùng được đúng một lần, chỉ bởi chủ sở hữu.
        $booking = $this->makeBooking();
        $booking->update(['user_id' => $user->id]);
        $this->actingAs($user)->post(route('bookings.promotion.store', $booking), ['promotion_code' => $voucher->code])->assertSessionHasNoErrors();
        $this->assertSame('50000.00', $booking->fresh()->discount_amount);
    }

    public function test_tier_is_based_on_lifetime_points_and_multiplier_applies(): void
    {
        $this->assertSame('new', User::resolveMemberTier(299));
        $this->assertSame('silver', User::resolveMemberTier(300));
        $this->assertSame('gold', User::resolveMemberTier(1000));
        $this->assertSame('platinum', User::resolveMemberTier(5000));

        $booking = $this->makeBooking();
        $booking->user->forceFill(['member_tier' => 'platinum', 'lifetime_points' => 2500])->save();
        $this->assertSame(24, app(LoyaltyService::class)->pointsFor($booking, $booking->user->fresh()));
    }

    public function test_admin_can_create_promotion_and_validation_is_vietnamese(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_active' => true])->save();

        $this->actingAs($admin)->post(route('admin.promotions.store'), [
            'name' => 'Sai', 'code' => 'ab', 'discount_type' => 'percentage', 'discount_value' => 150,
            'applies_to' => 'all', 'channel' => 'all',
        ])->assertSessionHasErrors(['code']);

        $this->actingAs($admin)->post(route('admin.promotions.store'), [
            'name' => 'Cuối tuần', 'code' => 'cuoi-tuan10', 'discount_type' => 'percentage', 'discount_value' => 10,
            'max_discount_amount' => 50000, 'applies_to' => 'all', 'channel' => 'all', 'is_active' => 1, 'usage_limit' => 100,
        ])->assertRedirect(route('admin.promotions.index'));
        $this->assertDatabaseHas('promotions', ['code' => 'CUOI-TUAN10', 'usage_limit' => 100, 'created_by' => $admin->id]);

        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill(['is_active' => true])->save();
        $this->actingAs($seller)->get(route('admin.promotions.index'))->assertForbidden();
    }
}
