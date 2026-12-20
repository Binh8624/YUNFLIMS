<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Cinema;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/** Hủy toàn bộ suất chiếu sắp tới của một phòng (phòng gặp sự cố). */
class RoomShowtimeCancellationTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();

        return $admin;
    }

    private function pay(Booking $booking): void
    {
        $payment = app(PaymentService::class)->initiate($booking, 'mock', 'mock');
        $payload = [
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'MOCK-'.Str::random(8),
            'amount' => (string) $payment->amount,
            'status' => 'success',
            'nonce' => Str::random(8),
        ];
        $payload['signature'] = (new MockGateway)->sign($payload);
        $this->postJson(route('payment.webhook', ['gateway' => 'mock']), $payload)->assertOk();
        $this->assertTrue($booking->fresh()->isPaid());
    }

    private function extraShowtime(Showtime $base, int $daysAhead, string $status = 'scheduled'): Showtime
    {
        return Showtime::create([
            'movie_id' => $base->movie_id,
            'room_id' => $base->room_id,
            'format_id' => $base->format_id,
            'starts_at' => Carbon::now()->addDays($daysAhead),
            'ends_at' => Carbon::now()->addDays($daysAhead)->addMinutes(90),
            'price' => 80000,
            'status' => $status,
        ]);
    }

    /** Phòng có: suất ngày mai đã bán vé (đơn đã trả), suất ngày kia chưa ai đặt, suất ngày kìa có đơn chờ thanh toán. */
    private function roomWithShowtimes(): array
    {
        $paid = $this->makeBooking();
        $this->pay($paid);
        $showtime = $paid->showtime;
        $empty = $this->extraShowtime($showtime, 2);
        $pendingShowtime = $this->extraShowtime($showtime, 3);
        $pending = Booking::create([
            'user_id' => $paid->user_id,
            'showtime_id' => $pendingShowtime->id,
            'booking_code' => Booking::generateBookingCode(),
            'total_amount' => 80000,
            'status' => 'pending',
            'payment_status' => 'pending',
            'hold_expires_at' => now()->addMinutes(5),
            'qr_code' => Booking::generateQrSvg('test-'.Str::random(6)),
            'ticket_status' => 'available',
        ]);
        $pending->bookingSeats()->create([
            'showtime_id' => $pendingShowtime->id,
            'seat_id' => $showtime->room->seats()->orderBy('seat_number')->first()->id,
            'price' => 80000,
        ]);
        $past = $this->extraShowtime($showtime, -1);

        return compact('paid', 'showtime', 'empty', 'pendingShowtime', 'pending', 'past');
    }

    public function test_preview_shows_showtimes_tickets_and_refund_total(): void
    {
        ['showtime' => $showtime] = $this->roomWithShowtimes();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.rooms.cancel-showtimes', $showtime->room))
            ->assertOk()
            ->assertSee('Hủy 3 suất chiếu')
            ->assertSee('160.000đ');

        $preview = $response->viewData('preview');
        $this->assertSame(3, $preview['showtime_count']);
        $this->assertSame(1, $preview['empty_showtime_count']);
        $this->assertSame(1, $preview['paid_booking_count']);
        $this->assertSame(2, $preview['ticket_count']);
        $this->assertSame(160000.0, $preview['refund_total']);
        $this->assertSame(1, $preview['pending_booking_count']);
    }

    public function test_cancelling_refunds_paid_orders_releases_pending_ones_and_emails_customers(): void
    {
        $data = $this->roomWithShowtimes();
        $otherRoomBooking = $this->makeBooking();

        $this->actingAs($this->admin())
            ->post(route('admin.rooms.cancel-showtimes.store', $data['showtime']->room), [
                'from' => now(config('app.timezone'))->toDateString(),
                'reason' => 'Máy chiếu hỏng',
                'confirm_text' => 'hủy',
                'expected_count' => 3,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.rooms.cancel-showtimes', $data['showtime']->room))
            ->assertSessionHas('cancellation_result', fn ($result) => $result['showtime_count'] === 3
                && $result['refunded_count'] === 1
                && $result['released_count'] === 1
                && $result['emails_queued'] === 1
                && $result['failures'] === []);

        foreach (['showtime', 'empty', 'pendingShowtime'] as $key) {
            $this->assertSame('cancelled', $data[$key]->fresh()->status, $key);
        }
        $this->assertSame('scheduled', $data['past']->fresh()->status);
        $this->assertSame('scheduled', $otherRoomBooking->showtime->fresh()->status);

        $paid = $data['paid']->fresh();
        $this->assertNotNull($paid, 'Đơn vé không được xóa');
        $this->assertSame('refunded', $paid->payment_status);
        $this->assertSame('Suất chiếu bị hủy: Máy chiếu hỏng', $paid->cancel_reason);
        $this->assertSame(Payment::STATUS_REFUNDED, Payment::where('booking_id', $paid->id)->value('status'));
        $this->assertSame(0, $paid->bookingSeats()->whereNull('released_at')->count());

        $pending = $data['pending']->fresh();
        $this->assertSame('cancelled', $pending->status);
        $this->assertSame(0, $pending->bookingSeats()->whereNull('released_at')->count());

        $log = EmailLog::where('booking_id', $paid->id)->where('type', EmailLog::TYPE_SHOWTIME_CANCELLED)->first();
        $this->assertNotNull($log);
        $this->assertSame($paid->user->email, $log->recipient);
    }

    public function test_cancellation_email_shows_reason_and_refund_amount(): void
    {
        $data = $this->roomWithShowtimes();
        $this->actingAs($this->admin())
            ->post(route('admin.rooms.cancel-showtimes.store', $data['showtime']->room), [
                'from' => now(config('app.timezone'))->toDateString(),
                'reason' => 'Mất điện toàn rạp',
                'confirm_text' => 'HỦY',
                'expected_count' => 3,
            ])->assertSessionHasNoErrors();

        $html = (new \App\Mail\ShowtimeCancelledMail($data['paid']->fresh()))->render();
        $this->assertStringContainsString('Mất điện toàn rạp', $html);
        $this->assertStringContainsString('160.000đ', $html);
        $this->assertStringContainsString($data['paid']->booking_code, $html);
    }

    public function test_wrong_confirmation_word_cancels_nothing(): void
    {
        $data = $this->roomWithShowtimes();

        $this->actingAs($this->admin())
            ->post(route('admin.rooms.cancel-showtimes.store', $data['showtime']->room), [
                'from' => now(config('app.timezone'))->toDateString(),
                'reason' => 'Máy chiếu hỏng',
                'confirm_text' => 'ok',
                'expected_count' => 3,
            ])
            ->assertSessionHasErrors('confirm_text');

        $this->assertSame('scheduled', $data['showtime']->fresh()->status);
        $this->assertTrue($data['paid']->fresh()->isPaid());
    }

    public function test_schedule_changed_since_preview_asks_to_review_again(): void
    {
        $data = $this->roomWithShowtimes();

        $this->actingAs($this->admin())
            ->post(route('admin.rooms.cancel-showtimes.store', $data['showtime']->room), [
                'from' => now(config('app.timezone'))->toDateString(),
                'reason' => 'Máy chiếu hỏng',
                'confirm_text' => 'HUY',
                'expected_count' => 2,
            ])
            ->assertSessionHasErrors('expected_count');

        $this->assertSame('scheduled', $data['empty']->fresh()->status);
    }

    public function test_date_range_limits_which_showtimes_are_cancelled(): void
    {
        $data = $this->roomWithShowtimes();
        $tomorrow = now(config('app.timezone'))->addDay()->toDateString();

        $this->actingAs($this->admin())
            ->post(route('admin.rooms.cancel-showtimes.store', $data['showtime']->room), [
                'from' => $tomorrow,
                'to' => $tomorrow,
                'reason' => 'Bảo trì một ngày',
                'confirm_text' => 'HỦY',
                'expected_count' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $data['showtime']->fresh()->status);
        $this->assertSame('scheduled', $data['empty']->fresh()->status);
        $this->assertSame('scheduled', $data['pendingShowtime']->fresh()->status);
    }

    public function test_branch_manager_cannot_cancel_another_cinemas_room(): void
    {
        $data = $this->roomWithShowtimes();
        $otherCinema = Cinema::create(['name' => 'Khác '.Str::random(5), 'address' => 'x', 'city' => 'Hà Nội', 'is_active' => true]);
        $manager = User::factory()->create();
        $manager->forceFill(['is_active' => true, 'role' => User::ROLE_BRANCH_MANAGER])->save();
        $manager->cinemas()->attach($otherCinema->id);

        $this->actingAs($manager)
            ->get(route('admin.rooms.cancel-showtimes', $data['showtime']->room))
            ->assertForbidden();
        $this->actingAs($manager)
            ->post(route('admin.rooms.cancel-showtimes.store', $data['showtime']->room), [
                'from' => now(config('app.timezone'))->toDateString(),
                'reason' => 'Máy chiếu hỏng',
                'confirm_text' => 'HỦY',
                'expected_count' => 3,
            ])
            ->assertForbidden();
        $this->assertSame('scheduled', $data['showtime']->fresh()->status);
    }
}
