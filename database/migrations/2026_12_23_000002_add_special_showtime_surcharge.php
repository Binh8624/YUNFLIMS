<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ô "Suất chiếu đặc biệt" chỉ có tác dụng khi có quy tắc giá cho suất đặc biệt.
 * Đưa quy tắc đó vào khung phụ thu: nếu rạp đã tự tạo một quy tắc chung cho suất đặc biệt thì dùng lại,
 * nếu chưa có thì tạo sẵn mức tăng 50% (admin sửa hoặc tắt ở trang Giá vé).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('pricing_rules')->where('preset', 'special')->exists()) {
            return;
        }

        $existing = DB::table('pricing_rules')
            ->whereNull('preset')
            ->where('is_special', true)
            ->whereNull('seat_type')->whereNull('format_id')
            ->whereNull('time_start')->whereNull('valid_from')->whereNull('valid_until')
            ->where('day_type', 'any')
            ->whereIn('adjustment_type', ['increase_fixed', 'increase_percent'])
            ->orderByDesc('is_active')->orderBy('id')
            ->first();

        if ($existing) {
            DB::table('pricing_rules')->where('id', $existing->id)->update([
                'preset' => 'special', 'priority' => max(1, (int) $existing->priority), 'updated_at' => now(),
            ]);

            return;
        }

        DB::table('pricing_rules')->insert([
            'name' => 'Phụ thu suất chiếu đặc biệt',
            'preset' => 'special',
            'seat_type' => null,
            'format_id' => null,
            'day_type' => 'any',
            'time_start' => null,
            'time_end' => null,
            'is_special' => true,
            'valid_from' => null,
            'valid_until' => null,
            'priority' => 1,
            'amount_type' => 'surcharge',
            'adjustment_type' => 'increase_percent',
            'amount' => 50,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('pricing_rules')->where('preset', 'special')->update(['preset' => null]);
    }
};
