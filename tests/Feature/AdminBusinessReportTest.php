<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class AdminBusinessReportTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function manager(int $cinemaId): User
    {
        $user = User::factory()->create(['role' => User::ROLE_BRANCH_MANAGER]);
        $user->forceFill(['is_active' => true])->save();
        $user->cinemas()->sync([$cinemaId]);

        return $user;
    }

    private function paidWithFood(float $discount, float $food): Booking
    {
        $booking = $this->makeBooking(); // 2 vé × 80.000
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'payment_method' => 'cash_counter', 'discount_amount' => $discount]);
        ConcessionOrder::create([
            'order_code' => ConcessionOrder::generateOrderCode(),
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'cinema_id' => $booking->showtime->room->cinema_id,
            'total_amount' => $food,
            'status' => 'paid',
            'fulfillment_status' => 'pending',
            'payment_method' => 'cash_counter',
            'paid_at' => now(),
        ]);

        return $booking->fresh();
    }

    public function test_report_combines_tickets_food_and_discounts_within_assigned_cinemas_only(): void
    {
        $mine = $this->paidWithFood(20000, 50000);
        $foreign = $this->paidWithFood(0, 999000);
        $manager = $this->manager($mine->showtime->room->cinema_id);

        $response = $this->actingAs($manager)->get(route('admin.reports.index', ['group' => 'week']))->assertOk();
        $summary = $response->viewData('summary');

        $this->assertSame(160000.0, $summary['ticket_revenue']);
        $this->assertSame(50000.0, $summary['food_revenue']);
        $this->assertSame(20000.0, $summary['discount']);
        $this->assertSame(190000.0, $summary['net_revenue']);
        $this->assertSame(2, $summary['tickets']);
        $this->assertSame(190000.0, $response->viewData('trend')->sum('net'));
        $this->assertCount(1, $response->viewData('cinemaRevenue'));
        $this->assertSame($mine->showtime->movie->title, $response->viewData('movieRevenue')->first()->title);
        $response->assertDontSee($foreign->showtime->room->cinema->name);

        // Rạp ngoài phạm vi bị chặn khi lọc trực tiếp.
        $this->actingAs($manager)->get(route('admin.reports.index', ['cinema_id' => $foreign->showtime->room->cinema_id]))->assertForbidden();
    }

    public function test_occupancy_staff_activity_and_pending_payments_use_real_rows(): void
    {
        $booking = $this->paidWithFood(0, 0);
        $cinemaId = $booking->showtime->room->cinema_id;
        $seller = User::factory()->create(['role' => User::ROLE_TICKET_SELLER]);
        $booking->update(['sold_by' => $seller->id]);
        $booking->bookingSeats()->first()->update(['ticket_status' => 'used', 'ticket_used_at' => now(), 'checked_in_by' => $seller->id]);

        $pendingBooking = $this->makeBooking();
        $pendingBooking->showtime->room->update(['cinema_id' => $cinemaId, 'name' => 'Pending room']);
        Payment::create([
            'booking_id' => $pendingBooking->id, 'gateway' => 'vnpay', 'method' => 'vnpay',
            'order_ref' => 'YFT'.Str::upper(Str::random(10)), 'amount' => 160000, 'status' => 'pending',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $manager = $this->manager($cinemaId);
        $response = $this->actingAs($manager)->get(route('admin.reports.index', [
            'from' => now()->toDateString(), 'to' => now()->addDays(2)->toDateString(),
        ]))->assertOk();

        $room = $response->viewData('roomOccupancy')->firstWhere('room', $booking->showtime->room->name);
        $this->assertSame(2, (int) $room->sold);
        $this->assertSame(4, (int) $room->capacity);
        $this->assertSame(50.0, $room->occupancy);

        $staff = $response->viewData('staffActivity')->firstWhere('name', $seller->name);
        $this->assertSame(1, $staff->ticket_orders);
        $this->assertSame(1, $staff->scans);

        $this->assertSame(1, $response->viewData('attention')['pending_count']);
        $response->assertSee('Giao dịch cần chú ý');

        $this->actingAs($manager)->get(route('admin.dashboard'))->assertOk()->assertSee('Giao dịch online đang chờ');
    }

    public function test_csv_export_contains_all_sections(): void
    {
        $booking = $this->paidWithFood(10000, 30000);
        $manager = $this->manager($booking->showtime->room->cinema_id);

        $response = $this->actingAs($manager)->get(route('admin.reports.export'));
        $response->assertOk();
        $csv = $response->streamedContent();
        foreach (['TỔNG QUAN', 'THEO KỲ', 'THEO RẠP', 'PHIM', 'ĐỒ ĂN', 'LẤP ĐẦY THEO PHÒNG', 'NHÂN VIÊN'] as $section) {
            $this->assertStringContainsString($section, $csv);
        }
        $this->assertMatchesRegularExpression('/"?Thực thu"?,180000/u', $csv);
    }
}
