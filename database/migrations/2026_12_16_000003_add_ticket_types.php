<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Giá vé theo đối tượng: mỗi ghế trong đơn có loại vé (người lớn, HSSV/U22, trẻ em)
 * và bảng cài đặt giá cho từng loại vé đặc biệt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->string('ticket_type', 20)->default('adult')->after('price');
        });

        Schema::create('ticket_type_prices', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_type', 20)->unique();
            $table->boolean('is_active')->default(false);
            // fixed_price: đồng giá; decrease_fixed: giảm số tiền; decrease_percent: giảm phần trăm.
            $table->string('adjustment_type', 20)->default('fixed_price');
            $table->decimal('amount', 12, 2)->default(0);
            // any: mọi ngày; weekday: chỉ ngày thường (không áp dụng cuối tuần và ngày lễ).
            $table->string('day_type', 10)->default('any');
            $table->json('seat_types')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('ticket_type_prices')->insert([
            ['ticket_type' => 'student', 'is_active' => true, 'adjustment_type' => 'fixed_price', 'amount' => 55000,
                'day_type' => 'any', 'seat_types' => json_encode(['standard', 'vip']), 'created_at' => $now, 'updated_at' => $now],
            ['ticket_type' => 'child', 'is_active' => true, 'adjustment_type' => 'fixed_price', 'amount' => 50000,
                'day_type' => 'any', 'seat_types' => json_encode(['standard', 'vip']), 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_type_prices');
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropColumn('ticket_type');
        });
    }
};
