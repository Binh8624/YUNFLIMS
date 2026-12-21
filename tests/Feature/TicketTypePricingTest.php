<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Seat;
use App\Models\TicketTypePrice;
use App\Models\User;
use App\Services\TicketTypePricing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class TicketTypePricingTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setType('student', ['is_active' => true, 'adjustment_type' => 'fixed_price', 'amount' => 55000, 'day_type' => 'any', 'seat_types' => ['standard', 'vip']]);
        $this->setType('child', ['is_active' => true, 'adjustment_type' => 'fixed_price', 'amount' => 50000, 'day_type' => 'any', 'seat_types' => ['standard', 'vip']]);
    }

    private function setType(string $type, array $values): void
    {
        TicketTypePrice::query()->updateOrCreate(['ticket_type' => $type], $values);
    }

    private function startOnWeekday(Booking $booking, bool $weekend = false): void
    {
        $day = Carbon::now()->addDays(2)->startOfDay();
        while ($day->isWeekend() !== $weekend) {
            $day->addDay();
        }
        $booking->showtime->update(['starts_at' => $day->copy()->setTime(19, 0), 'ends_at' => $day->copy()->setTime(20, 30)]);
    }

    private function ticketTypes(Booking $booking, array $types)
    {
        return $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), ['ticket_types' => $types]);
    }

    public function test_price_rules_for_each_ticket_type(): void
    {
        $booking = $this->makeBooking();
        $this->startOnWeekday($booking);
        $showtime = $booking->showtime->fresh();
        $pricing = app(TicketTypePricing::class);

        $this->assertSame(80000.0, $pricing->priceFor($showtime, 'standard', 80000, 'adult'));
        $this->assertSame(55000.0, $pricing->priceFor($showtime, 'standard', 80000, 'student'));
        $this->assertSame(50000.0, $pricing->priceFor($showtime, 'vip', 80000, 'child'));
        // Giá ưu đãi không bao giờ đắt hơn giá thường.
        $this->assertSame(45000.0, $pricing->priceFor($showtime, 'standard', 45000, 'student'));
        // Ghế đôi không bán vé ưu đãi.
        $this->assertNull($pricing->priceFor($showtime, 'couple', 160000, 'student'));

        $this->setType('student', ['adjustment_type' => 'decrease_percent', 'amount' => 25]);
        $this->assertSame(60000.0, app(TicketTypePricing::class)->priceFor($showtime, 'standard', 80000, 'student'));
        $this->setType('student', ['adjustment_type' => 'decrease_fixed', 'amount' => 30000]);
        $this->assertSame(50000.0, app(TicketTypePricing::class)->priceFor($showtime, 'standard', 80000, 'student'));
        $this->setType('student', ['is_active' => false]);
        $this->assertNull(app(TicketTypePricing::class)->priceFor($showtime, 'standard', 80000, 'student'));
    }

    public function test_weekday_only_offer_and_child_ticket_age_rating(): void
    {
        $booking = $this->makeBooking();
        $this->startOnWeekday($booking, weekend: true);
        $this->setType('student', ['day_type' => 'weekday']);

        $offers = app(TicketTypePricing::class)->offersFor($booking->showtime->fresh());
        $this->assertArrayNotHasKey('student', $offers);
        $this->assertArrayHasKey('child', $offers);

        $booking->showtime->movie->update(['age_rating' => 'T16']);
        $offers = app(TicketTypePricing::class)->offersFor($booking->showtime->fresh()->load('movie'));
        $this->assertArrayNotHasKey('child', $offers);
    }

    public function test_customer_chooses_ticket_types_on_payment_page(): void
    {
        $booking = $this->makeBooking();
        $this->startOnWeekday($booking);
        $seats = $booking->bookingSeats()->orderBy('seat_id')->pluck('seat_id')->all();

        $this->actingAs($booking->user)->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertSee('Loại vé')
            ->assertSee('HSSV / dưới 22 tuổi · 55.000 đ', false);

        $this->ticketTypes($booking, [$seats[0] => 'student', $seats[1] => 'adult'])->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame(135000.0, (float) $booking->total_amount);
        $this->assertSame('student', $booking->bookingSeats()->where('seat_id', $seats[0])->value('ticket_type'));
        $this->assertSame(55000.0, (float) $booking->bookingSeats()->where('seat_id', $seats[0])->value('price'));

        // Đổi lại người lớn thì giá quay về như cũ.
        $this->ticketTypes($booking, [$seats[0] => 'adult', $seats[1] => 'adult']);
        $this->assertSame(160000.0, (float) $booking->fresh()->total_amount);
    }

    public function test_voucher_is_recalculated_after_ticket_type_change(): void
    {
        $booking = $this->makeBooking();
        $this->startOnWeekday($booking);
        $promotion = Promotion::create([
            'name' => 'Giảm 10%', 'code' => 'TT'.Str::upper(Str::random(6)), 'discount_type' => Promotion::TYPE_PERCENTAGE,
            'discount_value' => 10, 'min_order_amount' => 0, 'usage_count' => 0, 'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_ALL, 'is_active' => true,
        ]);
        $this->actingAs($booking->user)->post(route('bookings.promotion.store', $booking), ['promotion_code' => $promotion->code])->assertSessionHasNoErrors();
        $this->assertSame(16000.0, (float) $booking->fresh()->discount_amount);

        $seats = $booking->bookingSeats()->pluck('seat_id')->all();
        $this->ticketTypes($booking, array_fill_keys($seats, 'student'))->assertSessionHasNoErrors();

        $this->assertSame(110000.0, (float) $booking->fresh()->total_amount);
        $this->assertSame(11000.0, (float) $booking->fresh()->discount_amount);
    }

    public function test_ticket_type_change_is_refused_when_not_allowed(): void
    {
        $booking = $this->makeBooking();
        $this->startOnWeekday($booking);
        $seats = $booking->bookingSeats()->pluck('seat_id')->all();

        // Người khác không đổi được.
        $stranger = User::factory()->create();
        $stranger->forceFill(['is_active' => true])->save();
        $this->actingAs($stranger)->post(route('bookings.ticket-types', $booking), ['ticket_types' => [$seats[0] => 'student']])->assertForbidden();

        // Ghế đôi không có vé ưu đãi.
        Seat::whereKey($seats[0])->update(['seat_type' => 'couple']);
        $this->ticketTypes($booking, [$seats[0] => 'student'])->assertSessionHasErrors('ticket_types');
        $this->assertSame(160000.0, (float) $booking->fresh()->total_amount);
        Seat::whereKey($seats[0])->update(['seat_type' => 'standard']);

        // Đang thanh toán online dở thì không đổi giá được.
        Payment::create([
            'booking_id' => $booking->id, 'gateway' => 'mock', 'method' => 'mock_test', 'order_ref' => 'TT-'.Str::random(10),
            'amount' => 160000, 'status' => Payment::STATUS_PENDING, 'idempotency_key' => (string) Str::uuid(),
        ]);
        $this->ticketTypes($booking, [$seats[0] => 'student'])->assertSessionHasErrors('ticket_types');

        // Đơn đã thanh toán thì không đổi được.
        Payment::where('booking_id', $booking->id)->delete();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now()]);
        $this->ticketTypes($booking, [$seats[0] => 'student'])->assertSessionHasErrors('ticket_types');
        $this->assertSame(160000.0, (float) $booking->fresh()->total_amount);
    }

    public function test_counter_sale_with_student_ticket_and_scanner_reminder(): void
    {
        $existing = $this->makeBooking();
        $this->startOnWeekday($existing);
        $showtime = $existing->showtime->fresh();
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $seller->forceFill(['is_active' => true])->save();
        $seller->cinemas()->sync([$showtime->room->cinema_id]);
        $seatIds = Seat::where('room_id', $showtime->room_id)->whereIn('seat_number', [3, 4])->orderBy('seat_number')->pluck('id')->all();

        $this->openShift($seller, (int) $showtime->room->cinema_id);
        $sale = fn (array $counts, bool $proofChecked = true) => $this->actingAs($seller)->post(route('staff.pos.store'), [
            'cinema_id' => $showtime->room->cinema_id, 'showtime_id' => $showtime->id, 'seat_ids' => $seatIds,
            'customer_name' => 'Khách quầy', 'customer_phone' => '0901234567', 'pos_request_key' => (string) Str::uuid(),
            'ticket_counts' => $counts, 'proof_checked' => $proofChecked,
        ]);

        $sale(['student' => 3])->assertSessionHasErrors('ticket_types');
        $sale(['student' => 1], false)->assertSessionHasErrors('proof_checked');
        $sale(['student' => 1])->assertSessionHasNoErrors();

        $booking = Booking::where('sold_by', $seller->id)->latest('id')->firstOrFail();
        $this->assertSame(135000.0, (float) $booking->total_amount);
        $studentSeat = $booking->bookingSeats()->where('ticket_type', 'student')->firstOrFail();
        $this->assertSame(55000.0, (float) $studentSeat->price);

        $checker = User::factory()->create(['role' => User::ROLE_TICKET_CHECKER]);
        $checker->forceFill(['is_active' => true])->save();
        $checker->cinemas()->sync([$showtime->room->cinema_id]);
        config(['cinema.checkin_open_minutes' => 0]);

        $this->actingAs($checker)->postJson(route('staff.scanner.scan'), [
            'code' => $studentSeat->ticket_code, 'scan_type' => 'ticket', 'showtime_id' => $showtime->id,
        ])->assertOk()->assertJsonPath('valid', true)
            ->assertJsonPath('proof', null);
        // Bán tại quầy: nhân viên đã xem giấy tờ và vé giấy được in ngay.
        $this->assertSame('accepted', $studentSeat->fresh()->proof_status);
        $this->assertSame($seller->id, $studentSeat->fresh()->proof_checked_by);
        $this->assertNotNull($booking->fresh()->tickets_printed_at);
    }

    public function test_admin_saves_ticket_type_prices(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        $this->actingAs($admin)->get(route('admin.pricing.index'))->assertOk()->assertSee('Giá vé theo đối tượng');

        $payload = ['types' => [
            'student' => ['is_active' => '1', 'adjustment_type' => 'decrease_percent', 'amount' => 20, 'day_type' => 'weekday', 'seat_types' => ['standard']],
            'child' => ['is_active' => '0', 'adjustment_type' => 'fixed_price', 'amount' => 45000, 'day_type' => 'any', 'seat_types' => ['standard', 'vip']],
        ]];
        $this->actingAs($admin)->post(route('admin.pricing.ticket-types'), $payload)->assertSessionHasNoErrors();

        $student = TicketTypePrice::where('ticket_type', 'student')->first();
        $this->assertTrue($student->is_active);
        $this->assertSame('decrease_percent', $student->adjustment_type);
        $this->assertSame(['standard'], $student->seat_types);
        $this->assertFalse(TicketTypePrice::where('ticket_type', 'child')->value('is_active'));

        $payload['types']['student']['amount'] = 150;
        $this->actingAs($admin)->post(route('admin.pricing.ticket-types'), $payload)->assertSessionHasErrors('types');

        $customer = User::factory()->create();
        $customer->forceFill(['is_active' => true, 'role' => User::ROLE_CUSTOMER])->save();
        $this->actingAs($customer)->post(route('admin.pricing.ticket-types'), $payload)->assertForbidden();
    }
}
