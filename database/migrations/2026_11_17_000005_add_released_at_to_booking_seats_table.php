<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('booking_seats', 'released_at')) {
            Schema::table('booking_seats', function (Blueprint $table) {
                $table->timestamp('released_at')->nullable()->after('price');
            });
        }

        DB::table('booking_seats')
            ->whereIn('booking_id', DB::table('bookings')->where('status', 'cancelled')->select('id'))
            ->whereNull('released_at')
            ->update([
                'released_at' => DB::raw('(SELECT updated_at FROM bookings WHERE bookings.id = booking_seats.booking_id)'),
            ]);

        $duplicates = DB::table('booking_seats as bs')
            ->join('bookings as b', 'b.id', '=', 'bs.booking_id')
            ->whereIn('b.status', ['pending', 'confirmed'])
            ->whereNull('bs.released_at')
            ->select('bs.showtime_id', 'bs.seat_id')
            ->groupBy('bs.showtime_id', 'bs.seat_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $rows = DB::table('booking_seats as bs')
                ->join('bookings as b', 'b.id', '=', 'bs.booking_id')
                ->whereIn('b.status', ['pending', 'confirmed'])
                ->whereNull('bs.released_at')
                ->where('bs.showtime_id', $duplicate->showtime_id)
                ->where('bs.seat_id', $duplicate->seat_id)
                ->select('bs.id', 'b.status', 'b.payment_status')
                ->get()
                ->sort(function ($left, $right) {
                    $rank = fn ($row) => ($row->status === 'confirmed' ? 2 : 0)
                        + ($row->payment_status === 'paid' ? 1 : 0);

                    return [$rank($right), $right->id] <=> [$rank($left), $left->id];
                });

            $keep = $rows->shift();

            if ($keep) {
                DB::table('booking_seats')
                    ->whereIn('id', $rows->pluck('id')->all())
                    ->update(['released_at' => now()]);
            }
        }

        // SQLite không hỗ trợ cột GENERATED STORED thêm bằng ALTER TABLE,
        // nên dùng partial unique index để chặn trùng ghế đang hoạt động.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS booking_seats_active_unique '
                .'ON booking_seats (showtime_id, seat_id) WHERE released_at IS NULL'
            );

            return;
        }

        DB::statement(
            "ALTER TABLE booking_seats ADD COLUMN active_seat_key VARCHAR(64)
             GENERATED ALWAYS AS (IF(released_at IS NULL, CONCAT(showtime_id, '-', seat_id), NULL)) STORED"
        );
        DB::statement('ALTER TABLE booking_seats ADD UNIQUE INDEX booking_seats_active_unique (active_seat_key)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS booking_seats_active_unique');
        } else {
            DB::statement('ALTER TABLE booking_seats DROP INDEX booking_seats_active_unique');
            DB::statement('ALTER TABLE booking_seats DROP COLUMN active_seat_key');
        }

        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropColumn('released_at');
        });
    }
};
