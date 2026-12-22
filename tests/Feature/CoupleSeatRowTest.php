<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\Room;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Ghế đôi là ghế cố định theo cả hàng: chỉ thêm bằng hàng mới, hàng 10 chỗ = 5 ghế đôi. */
class CoupleSeatRowTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoom(): array
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_active' => true, 'role' => User::ROLE_SUPER_ADMIN])->save();
        $cinema = Cinema::create(['name' => 'Rạp ghế đôi '.Str::random(5), 'address' => 'x', 'city' => 'Hà Nội', 'is_active' => true]);
        $room = Room::create(['cinema_id' => $cinema->id, 'room_code' => 'C'.Str::upper(Str::random(8)), 'name' => 'Phòng đôi', 'total_seats' => 40, 'is_active' => true]);

        return [$admin, $room];
    }

    public function test_couple_row_of_ten_places_becomes_five_couple_seats(): void
    {
        [$admin, $room] = $this->setUpRoom();
        $this->actingAs($admin)->post(route('admin.rooms.seats.rows.store', $room), ['row_number' => 1, 'seat_count' => 10, 'seat_type' => 'standard'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.rooms.seats.rows.store', $room), ['row_number' => 2, 'seat_count' => 10, 'seat_type' => 'couple'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, '5 ghế đôi'));

        $this->assertSame(['B1', 'B2', 'B3', 'B4', 'B5'], $room->seats()->where('row_number', 2)->orderBy('seat_number')->pluck('seat_code')->all());
        $this->assertSame(5, $room->seats()->where('seat_type', 'couple')->count());

        // Thêm cột không chạm vào hàng ghế đôi.
        $this->actingAs($admin)->post(route('admin.rooms.seats.columns.store', $room), ['seat_number' => 11, 'seat_type' => 'standard'])->assertSessionHasNoErrors();
        $this->assertSame(1, $room->seats()->where('seat_number', 11)->count());
        $this->assertSame(5, $room->seats()->where('row_number', 2)->count());
    }

    public function test_single_seat_cannot_become_a_lone_couple_seat_and_existing_lone_couple_can_be_fixed(): void
    {
        [$admin, $room] = $this->setUpRoom();
        $this->actingAs($admin)->post(route('admin.rooms.seats.rows.store', $room), ['row_number' => 1, 'seat_count' => 4, 'seat_type' => 'standard']);
        $seat = $room->seats()->where('seat_code', 'A1')->first();

        $this->actingAs($admin)->put(route('admin.rooms.seats.update', [$room, $seat]), ['row_number' => 1, 'seat_number' => 1, 'seat_type' => 'couple'])
            ->assertSessionHasErrors('seat_type');
        $this->assertSame('standard', $seat->fresh()->seat_type);

        $this->actingAs($admin)->post(route('admin.rooms.seats.store', $room), ['row_number' => 1, 'seat_number' => 5, 'seat_type' => 'couple', 'is_active' => 1])
            ->assertSessionHasErrors('seat_type');

        // Ghế đôi lẻ có sẵn từ trước: trang báo, và đổi về Thường được.
        $seat->update(['seat_type' => 'couple']);
        $this->actingAs($admin)->get(route('admin.rooms.seats.index', $room))->assertOk()->assertSee('data-mixed-rows', false);
        $this->actingAs($admin)->put(route('admin.rooms.seats.update', [$room, $seat]), ['row_number' => 1, 'seat_number' => 1, 'seat_type' => 'standard'])
            ->assertSessionHasNoErrors();
        $this->assertSame('standard', $seat->fresh()->seat_type);
    }

    public function test_fix_command_turns_lone_couple_into_standard_and_adds_a_couple_row(): void
    {
        [, $room] = $this->setUpRoom();
        foreach (range(1, 10) as $number) {
            Seat::create(['room_id' => $room->id, 'row_number' => 1, 'seat_number' => $number, 'seat_code' => 'A'.$number, 'seat_type' => $number === 1 ? 'couple' : 'standard', 'is_active' => true]);
        }

        $this->artisan('seats:fix-couples', ['--add-row' => true])->assertSuccessful();

        $this->assertSame('standard', $room->seats()->where('seat_code', 'A1')->value('seat_type'));
        $this->assertSame(['B1', 'B2', 'B3', 'B4', 'B5'], $room->seats()->where('seat_type', 'couple')->orderBy('seat_number')->pluck('seat_code')->all());

        // Chạy lại không thêm gì nữa.
        $this->artisan('seats:fix-couples', ['--add-row' => true])->assertSuccessful();
        $this->assertSame(15, $room->seats()->count());
    }

    public function test_single_seat_rule_ignores_couple_rows(): void
    {
        [, $room] = $this->setUpRoom();
        foreach (range(1, 3) as $number) {
            Seat::create(['room_id' => $room->id, 'row_number' => 1, 'seat_number' => $number, 'seat_code' => 'A'.$number, 'seat_type' => 'couple', 'is_active' => true]);
        }
        $seats = $room->seats()->get();
        $middle = $seats->firstWhere('seat_code', 'A2');
        $this->assertSame([], app(\App\Services\SingleSeatRule::class)->orphanedSeatIds($seats, [], [$middle->id]));
    }
}
