<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConcessionProduct;
use App\Models\Promotion;
use App\Models\Seat;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

class StaffAreaRound2Test extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function staff(string $role, ?int $cinemaId): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->forceFill(['is_active' => true])->save();
        if ($cinemaId) {
            $user->cinemas()->sync([$cinemaId]);
        }

        return $user;
    }

    private function posSale(User $seller, Booking $reference, array $seatNumbers, array $items = [], ?string $code = null): Booking
    {
        $showtime = $reference->showtime;
        $key = (string) Str::uuid();
        $this->openShift($seller, (int) $showtime->room->cinema_id);
        $this->actingAs($seller)->post(route('staff.pos.store'), array_filter([
            'cinema_id' => $showtime->room->cinema_id,
            'showtime_id' => $showtime->id,
            'seat_ids' => Seat::where('room_id', $showtime->room_id)->whereIn('seat_number', $seatNumbers)->pluck('id')->all(),
            'customer_name' => 'Khách quầy',
            'customer_phone' => '0901234567',
            'items' => $items,
            'pos_request_key' => $key,
            'promotion_code' => $code,
        ]))->assertSessionHasNoErrors();

        return Booking::where('pos_request_key', $key)->firstOrFail();
    }

    public function test_staff_pages_use_the_staff_layout_without_customer_navigation(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking->showtime->room->cinema_id);

        $this->actingAs($seller)->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('NHÂN VIÊN')
            ->assertSee(route('staff.shifts.index'), false)
            ->assertDontSee('Đặt vé ngay');
    }

    public function test_pos_preselects_the_only_assigned_cinema(): void
    {
        $booking = $this->makeBooking();
        $cinemaId = $booking->showtime->room->cinema_id;
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);

        $this->actingAs($seller)->get(route('staff.pos.index'))
            ->assertOk()
            ->assertSee('value="'.$cinemaId.'" selected', false)
            ->assertDontSee('<option value="">Chọn rạp</option>', false);
        $this->actingAs($seller)->get(route('staff.concessions.index'))
            ->assertOk()
            ->assertSee('value="'.$cinemaId.'" selected', false);
    }

    public function test_shift_close_computes_expected_cash_from_real_sales(): void
    {
        $reference = $this->makeBooking();
        $cinemaId = $reference->showtime->room->cinema_id;
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);
        $colleague = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);
        $product = ConcessionProduct::create(['name' => 'Combo ca '.Str::random(4), 'category' => 'combo', 'price' => 50000, 'is_active' => true]);
        $promotion = Promotion::create([
            'name' => 'Giảm quầy', 'code' => 'POS'.Str::upper(Str::random(5)), 'discount_type' => Promotion::TYPE_FIXED,
            'discount_value' => 20000, 'min_order_amount' => 0, 'usage_count' => 0, 'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_POS, 'is_active' => true,
        ]);

        $this->actingAs($seller)->post(route('staff.shifts.store'), ['cinema_id' => $cinemaId, 'opening_cash' => 500000])
            ->assertRedirect(route('staff.shifts.index'));
        // Không được mở ca thứ hai khi ca cũ chưa đóng.
        $this->actingAs($seller)->post(route('staff.shifts.store'), ['cinema_id' => $cinemaId, 'opening_cash' => 0])
            ->assertSessionHasErrors('shift');
        $shift = StaffShift::where('user_id', $seller->id)->firstOrFail();

        $first = $this->posSale($seller, $reference, [3, 4], [$product->id => 2], $promotion->code); // 160k + 100k − 20k
        foreach (range(5, 8) as $number) {
            Seat::create(['room_id' => $reference->showtime->room_id, 'seat_code' => 'A'.$number, 'row_number' => 1, 'seat_number' => $number, 'seat_type' => 'standard', 'is_active' => true]);
        }
        $second = $this->posSale($seller, $reference, [5]); // 80k
        $this->assertSame('20000.00', $first->fresh()->discount_amount);

        // Tiền mặt dự kiến: 500k + (240k vé − 20k giảm) + 100k đồ ăn = 820k (giao dịch online không tính vào két).
        $this->actingAs($seller)->get(route('staff.shifts.index'))->assertOk()->assertSee('820.000 đ');

        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), [
            'counted_cash' => 810000,
            'handed_to' => $colleague->id,
            'note' => 'Thiếu 10k',
        ])->assertRedirect(route('staff.shifts.show', $shift));

        $shift->refresh();
        $this->assertFalse($shift->isOpen());
        $this->assertSame('320000.00', $shift->cash_sales);
        $this->assertSame('820000.00', $shift->expected_cash);
        $this->assertSame('-10000.00', $shift->cash_difference);
        $this->assertSame('240000.00', $shift->ticket_revenue);
        $this->assertSame('100000.00', $shift->food_revenue);
        $this->assertSame(3, $shift->ticket_count);
        $this->assertSame(2, $shift->booking_count);
        $this->assertSame($colleague->id, $shift->handed_to);

        // Đóng lại lần hai bị từ chối; số liệu đã chốt không đổi.
        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0])->assertSessionHasErrors('shift');
        $this->actingAs($seller)->get(route('staff.shifts.show', $shift))->assertOk()->assertSee('-10.000 đ');
    }

    public function test_shift_permissions(): void
    {
        $reference = $this->makeBooking();
        $cinemaId = $reference->showtime->room->cinema_id;
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);
        $other = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);
        $checker = $this->staff(User::ROLE_TICKET_CHECKER, $cinemaId);
        $foreign = $this->makeBooking()->showtime->room->cinema_id;

        // Soát vé không thu tiền nên không có ca thu ngân.
        $this->actingAs($checker)->get(route('staff.shifts.index'))->assertForbidden();
        // Không mở ca ở rạp không được phân công.
        $this->actingAs($seller)->post(route('staff.shifts.store'), ['cinema_id' => $foreign, 'opening_cash' => 0])->assertForbidden();

        $this->actingAs($seller)->post(route('staff.shifts.store'), ['cinema_id' => $cinemaId, 'opening_cash' => 0]);
        $shift = StaffShift::where('user_id', $seller->id)->firstOrFail();
        // Đồng nghiệp không xem hay đóng ca của người khác.
        $this->actingAs($other)->get(route('staff.shifts.show', $shift))->assertForbidden();
        $this->actingAs($other)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0])->assertForbidden();
        // Không được bàn giao cho người ngoài rạp.
        $outsider = $this->staff(User::ROLE_TICKET_SELLER, $foreign);
        $this->actingAs($seller)->post(route('staff.shifts.close', $shift), ['counted_cash' => 0, 'handed_to' => $outsider->id])
            ->assertSessionHasErrors('handed_to');
        // Quản lý chi nhánh của rạp xem được.
        $manager = $this->staff(User::ROLE_BRANCH_MANAGER, $cinemaId);
        $this->actingAs($manager)->get(route('staff.shifts.show', $shift))->assertOk();
    }

    public function test_receipt_and_food_report(): void
    {
        $reference = $this->makeBooking();
        $cinemaId = $reference->showtime->room->cinema_id;
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $cinemaId);
        $product = ConcessionProduct::create(['name' => 'Bắp phô mai '.Str::random(4), 'category' => 'combo', 'price' => 45000, 'is_active' => true]);
        $sale = $this->posSale($seller, $reference, [3, 4], [$product->id => 3]);

        $this->actingAs($seller)->get(route('staff.bookings.receipt', $sale))
            ->assertOk()
            ->assertSee('HÓA ĐƠN BÁN HÀNG')
            ->assertSee('3 x '.$product->name)
            ->assertSee('295.000 đ');

        $this->actingAs($seller)->get(route('staff.reports'))
            ->assertOk()
            ->assertSee('Doanh thu đồ ăn theo sản phẩm')
            ->assertSee($product->name)
            ->assertSee('135.000 đ');

        $outsider = $this->staff(User::ROLE_TICKET_SELLER, $this->makeBooking()->showtime->room->cinema_id);
        $this->actingAs($outsider)->get(route('staff.bookings.receipt', $sale))->assertForbidden();
    }
}
