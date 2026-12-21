<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\ConcessionOrderItem;
use App\Models\Showtime;
use App\Models\User;
use App\Services\CalendarDayService;
use App\Services\Ticket\CombinedTicketQr;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class AdminOperationsRulesTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $admin->forceFill(['is_active' => true])->save();

        return $admin;
    }

    private function paidWithFood(): array
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'payment_method' => 'cash_counter']);
        $order = ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'user_id' => $booking->user_id,
            'booking_id' => $booking->id,
            'cinema_id' => $booking->showtime->room->cinema_id,
            'total_amount' => 55000,
            'status' => 'paid',
            'paid_at' => now(),
            'fulfillment_status' => 'ready',
        ]);
        ConcessionOrderItem::create([
            'concession_order_id' => $order->id,
            'product_name' => 'Bắp rang bơ',
            'quantity' => 1,
            'unit_price' => 55000,
            'line_total' => 55000,
        ]);

        return [$booking->fresh(), $order];
    }

    public function test_booking_detail_is_vietnamese_and_shows_combined_qr(): void
    {
        [$booking] = $this->paidWithFood();

        $this->actingAs($this->admin())->get(route('admin.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Đã xác nhận')
            ->assertSee('Đã thanh toán')
            ->assertSee('Tiền mặt tại quầy')
            ->assertSee('Thường')
            ->assertSee('Mã QR tổng hợp')
            ->assertSee('Bắp rang bơ')
            ->assertSee(CombinedTicketQr::PREFIX.$booking->booking_code)
            ->assertDontSee('>confirmed<', false)
            ->assertDontSee('cash_counter');
    }

    public function test_combined_qr_is_one_line_with_movie_showtime_seats_and_food(): void
    {
        [$booking] = $this->paidWithFood();
        $payload = app(CombinedTicketQr::class)->payload($booking);

        $this->assertStringNotContainsString("\n", $payload);
        $this->assertStringContainsString($booking->showtime->room->cinema->name, $payload);
        $this->assertStringContainsString('Phim: '.$booking->showtime->movie->title, $payload);
        $this->assertStringContainsString('Ghế: A1', $payload);
        $this->assertStringContainsString('Bắp nước: 1 Bắp rang bơ', $payload);
        $this->assertStringEndsWith('YFQR:'.$booking->booking_code, $payload);
        $this->assertSame($booking->booking_code, CombinedTicketQr::bookingCodeFrom($payload));
        // QR kiểu cũ (nhiều dòng) vẫn đọc được.
        $this->assertSame($booking->booking_code, CombinedTicketQr::bookingCodeFrom("YUNFLIMS - VÉ TỔNG HỢP\nPhim: X\nYFQR:".$booking->booking_code));
    }

    public function test_door_scanner_sends_combined_qr_and_booking_code_to_the_counter(): void
    {
        config(['cinema.checkin_open_minutes' => 0]);
        [$booking, $order] = $this->paidWithFood();
        $staff = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $staff->forceFill(['is_active' => true])->save();
        $staff->cinemas()->sync([$booking->showtime->room->cinema_id]);
        $payload = app(CombinedTicketQr::class)->payload($booking);
        $seat = $booking->bookingSeats()->firstOrFail();

        // Cửa phòng chiếu: mã chung, mã đơn và vé ghế chưa in đều bị từ chối, kèm đường tới trang in vé.
        $this->actingAs($staff)->postJson(route('staff.scanner.scan'), ['code' => $payload, 'scan_type' => 'ticket'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'must_print')
            ->assertJsonPath('issue_url', route('staff.bookings.issue', $booking));
        $this->actingAs($staff)->postJson(route('staff.scanner.scan'), ['code' => $booking->booking_code, 'scan_type' => 'ticket', 'showtime_id' => $booking->showtime_id])
            ->assertStatus(422)->assertJsonPath('status', 'must_print');
        $this->actingAs($staff)->postJson(route('staff.scanner.scan'), ['code' => $seat->ticket_code, 'scan_type' => 'ticket', 'showtime_id' => $booking->showtime_id])
            ->assertStatus(422)->assertJsonPath('status', 'must_print');
        $this->actingAs($staff)->postJson(route('staff.scanner.scan'), ['code' => $payload, 'scan_type' => 'concession'])
            ->assertStatus(422)->assertJsonPath('status', 'must_print');
        $this->assertSame(0, $booking->bookingSeats()->where('ticket_status', 'used')->count());
        $this->assertSame('ready', $order->fresh()->fulfillment_status);

        // Quầy vé: quét mã chung, in vé giấy (mỗi ghế một vé, bắp nước một vé).
        $this->actingAs($staff)->post(route('staff.tickets.lookup'), ['code' => $payload])
            ->assertRedirect(route('staff.bookings.issue', $booking));
        $this->actingAs($staff)->get(route('staff.bookings.issue', $booking))->assertOk()->assertSee('In vé giấy');
        $this->actingAs($staff)->post(route('staff.bookings.issue.store', $booking))->assertSessionHasNoErrors();
        $this->assertNotNull($booking->fresh()->tickets_printed_at);
        $this->actingAs($staff)->get(route('staff.bookings.tickets', $booking))
            ->assertOk()
            ->assertSee('VÉ XEM PHIM')
            ->assertSee($seat->ticket_code)
            ->assertSee('VÉ BẮP NƯỚC')
            ->assertSee($order->order_code);

        // Sau khi in: vé giấy từng ghế vào được, vé bắp nước nhận được.
        $this->actingAs($staff)->postJson(route('staff.scanner.scan'), ['code' => $seat->ticket_code, 'scan_type' => 'ticket', 'showtime_id' => $booking->showtime_id])
            ->assertOk()->assertJsonPath('status', 'valid');
        $this->actingAs($staff)->postJson(route('staff.scanner.scan'), ['code' => $order->order_code, 'scan_type' => 'concession'])
            ->assertOk()->assertJsonPath('status', 'valid');
    }

    public function test_booking_list_auto_cancels_expired_holds_and_hides_failed_orders_by_default(): void
    {
        $expired = $this->makeBooking();
        $expired->update(['hold_expires_at' => now()->subMinutes(10)]);
        $paid = $this->makeBooking();
        $paid->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now()]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee($paid->booking_code)
            ->assertDontSee($expired->booking_code)
            ->assertSee('Đang ẩn');

        $this->assertSame('cancelled', $expired->fresh()->status);
        $this->assertSame('timeout', $expired->fresh()->payment_status);
        $this->assertSame(0, $expired->bookingSeats()->whereNull('released_at')->count());
        $this->assertDatabaseHas('bookings', ['id' => $expired->id]);

        $this->actingAs($admin)->get(route('admin.bookings.index', ['show_cancelled' => 1]))
            ->assertOk()
            ->assertSee($expired->booking_code)
            ->assertSee('Quá hạn thanh toán');
    }

    public function test_back_button_returns_to_the_filtered_list_the_admin_came_from(): void
    {
        $booking = $this->makeBooking();
        $admin = $this->admin();
        $list = route('admin.bookings.index', ['status' => 'pending', 'page' => 1]);

        // Trình duyệt gửi Referer là trang danh sách vừa xem (from() giả lập điều đó).
        $this->actingAs($admin)->from($list)->get(route('admin.bookings.show', $booking))
            ->assertOk()
            ->assertSee('href="'.e($list).'"', false);
    }

    public function test_seat_map_is_locked_on_a_day_the_room_has_a_showtime(): void
    {
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        $room = $showtime->room;
        $admin = $this->admin();
        $seat = $room->seats()->first();

        $today = now(config('app.timezone'))->setTime(23, 0);
        Showtime::create([
            'movie_id' => $showtime->movie_id,
            'room_id' => $room->id,
            'format_id' => $showtime->format_id,
            'starts_at' => $today,
            'ends_at' => $today->copy()->addMinutes(55),
            'price' => 80000,
            'status' => 'scheduled',
        ]);

        $this->actingAs($admin)->get(route('admin.rooms.seats.index', $room))
            ->assertOk()
            ->assertSee('Chưa sửa được sơ đồ phòng hôm nay');
        $this->actingAs($admin)->put(route('admin.rooms.seats.update', [$room, $seat]), ['row_number' => $seat->row_number, 'seat_number' => $seat->seat_number, 'seat_type' => 'standard', 'is_active' => 0])
            ->assertSessionHasErrors('room');
        $this->assertTrue((bool) $seat->fresh()->is_active);
        $this->actingAs($admin)->delete(route('admin.rooms.seats.destroy', [$room, $seat]))->assertSessionHasErrors('room');
        $this->assertNotNull($seat->fresh());

        $this->actingAs($admin)->put(route('admin.rooms.update', $room), [
            'cinema_id' => $room->cinema_id,
            'room_code' => $room->room_code,
            'name' => $room->name,
            'total_seats' => 10,
            'format_ids' => [$showtime->format_id],
            'is_active' => 1,
        ])->assertSessionHasErrors('room');
        $this->assertSame(4, (int) $room->fresh()->total_seats);
    }

    public function test_admin_payment_menu_is_gone(): void
    {
        $this->actingAs($this->admin())->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertDontSee('bi-credit-card', false);
        $this->actingAs($this->admin())->get('/admin/payments')->assertNotFound();
    }

    public function test_weekend_comes_from_the_time_service_and_falls_back_to_the_server_calendar(): void
    {
        config(['services.time_api.enabled' => true, 'services.time_api.base_url' => 'https://time.test/api']);
        Cache::flush();
        Http::fake([
            'time.test/api/Conversion/DayOfTheWeek/2026-12-12' => Http::response(['dayOfWeek' => 'Saturday']),
            'time.test/api/Conversion/DayOfTheWeek/2026-12-14' => Http::response(['dayOfWeek' => 'Monday']),
            '*' => Http::response('down', 503),
        ]);
        $calendar = new CalendarDayService;

        $this->assertSame(['day' => 'saturday', 'weekend' => true, 'source' => 'time.test'], $calendar->describe(Carbon::parse('2026-12-12 10:00')));
        $this->assertFalse($calendar->isWeekend(Carbon::parse('2026-12-14 10:00')));
        // Dịch vụ lỗi: dùng lịch máy chủ, không chặn đặt vé.
        $this->assertSame(['day' => 'sunday', 'weekend' => true, 'source' => 'local'], $calendar->describe(Carbon::parse('2026-12-13 10:00')));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/Conversion/DayOfTheWeek/2026-12-12'));
    }

    public function test_available_slots_show_day_type_and_automatic_weekend_price(): void
    {
        config(['services.time_api.enabled' => false]);
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        $saturday = now(config('app.timezone'))->next(Carbon::SATURDAY)->toDateString();
        \App\Models\PricingRule::create([
            'name' => 'Phụ thu cuối tuần '.Str::random(4),
            'day_type' => 'weekend',
            'adjustment_type' => 'increase_fixed',
            'amount_type' => 'fixed',
            'amount' => 20000,
            'priority' => 50,
            'is_active' => true,
        ]);
        $base = app(\App\Services\TicketPriceCalculator::class)->basePrices();

        $response = $this->actingAs($this->admin())->getJson(route('admin.showtimes.available-slots', [
            'movie_id' => $showtime->movie_id,
            'room_id' => $showtime->room_id,
            'format_id' => $showtime->format_id,
            'date' => $saturday,
        ]))->assertOk()
            ->assertJsonPath('day.type', 'weekend')
            ->assertJsonPath('day.type_label', 'Cuối tuần');

        $slot = $response->json('slots.0');
        $this->assertNotNull($slot);
        $this->assertEquals((float) $base['price'] + 20000, $slot['prices']['standard']);
    }
}
