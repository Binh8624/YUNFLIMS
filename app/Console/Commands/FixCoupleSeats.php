<?php

namespace App\Console\Commands;

use App\Models\Room;
use App\Models\Seat;
use App\Services\Booking\LockedSeatBookings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dọn ghế đôi lẻ: ghế đôi là ghế cố định theo cả hàng, nên ghế đôi đứng một mình trong hàng thường
 * được đổi về ghế thường. Có thể thêm một hàng ghế đôi ở cuối những phòng vừa được dọn.
 */
class FixCoupleSeats extends Command
{
    protected $signature = 'seats:fix-couples
        {--add-row : Thêm một hàng ghế đôi ở cuối mỗi phòng có ghế đôi lẻ (hàng 10 chỗ thành 5 ghế đôi)}
        {--dry-run : Chỉ in ra sẽ làm gì, không sửa dữ liệu}';

    protected $description = 'Đổi ghế đôi lẻ về cùng loại với các ghế khác trong hàng, và (tùy chọn) thêm hàng ghế đôi ở cuối phòng';

    public function handle(LockedSeatBookings $lockedSeats): int
    {
        $dry = (bool) $this->option('dry-run');
        $rooms = Room::with('cinema')->get();
        $touched = 0;

        foreach ($rooms as $room) {
            $seats = $room->seats()->orderBy('row_number')->orderBy('seat_number')->get();
            $lone = $seats->groupBy('row_number')
                ->filter(fn ($row) => $row->contains('seat_type', 'couple') && $row->contains(fn (Seat $seat) => $seat->seat_type !== 'couple'))
                ->flatten()
                ->where('seat_type', 'couple');
            if ($lone->isEmpty()) {
                continue;
            }
            $touched++;
            $name = ($room->cinema?->name ?? 'Rạp').' · '.$room->name;

            DB::transaction(function () use ($room, $seats, $lone, $lockedSeats, $dry, $name) {
                foreach ($lone as $seat) {
                    // Đổi về loại ghế phổ biến nhất của hàng đó (hàng VIP thì thành VIP).
                    $rowType = $seats->where('row_number', $seat->row_number)->where('seat_type', '!=', 'couple')
                        ->countBy('seat_type')->sortDesc()->keys()->first() ?? 'standard';
                    if ($lockedSeats->forSeat($seat)->isNotEmpty()) {
                        $this->warn("$name: bỏ qua ghế {$seat->seat_code} vì còn khách đặt ở suất sắp chiếu.");

                        continue;
                    }
                    $this->line("$name: đổi ghế đôi lẻ {$seat->seat_code} thành ghế ".\App\Support\Labels::seatType($rowType).' như các ghế khác trong hàng.');
                    if (! $dry) {
                        $seat->update(['seat_type' => $rowType]);
                    }
                }

                if (! $this->option('add-row')) {
                    return;
                }
                $lastRow = (int) $seats->max('row_number');
                if ($lastRow >= 26) {
                    $this->warn("$name: phòng đã đủ 26 hàng (A–Z), không thêm được hàng ghế đôi.");

                    return;
                }
                $places = (int) $seats->groupBy('row_number')->map->count()->max();
                $count = max(1, intdiv($places, 2));
                $row = $lastRow + 1;
                $letter = chr(64 + $row);
                $this->line("$name: thêm hàng $letter với $count ghế đôi ($letter"."1–$letter$count, ".($count * 2).' chỗ ngồi).');
                if ($dry) {
                    return;
                }
                $locked = Room::whereKey($room->id)->lockForUpdate()->firstOrFail();
                $needed = $locked->seats()->count() + $count;
                if ($needed > $locked->total_seats) {
                    $locked->update(['total_seats' => min(Room::MAX_SEATS, $needed)]);
                    $this->line("$name: tăng sức chứa phòng lên $needed ghế.");
                }
                for ($number = 1; $number <= $count; $number++) {
                    $locked->seats()->create([
                        'row_number' => $row,
                        'seat_number' => $number,
                        'seat_code' => $letter.$number,
                        'seat_type' => 'couple',
                        'is_active' => true,
                    ]);
                }
            });
        }

        $this->info($touched === 0 ? 'Không có phòng nào có ghế đôi lẻ.' : ($dry ? 'Chạy thử xong, chưa sửa gì.' : "Đã xử lý $touched phòng."));

        return self::SUCCESS;
    }
}
