<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('showtimes', 'is_special')) {
            Schema::table('showtimes', function (Blueprint $table) {
                $table->boolean('is_special')->default(false)->after('status');
            });
        }

        $addedAdjustmentType = ! Schema::hasColumn('pricing_rules', 'adjustment_type');

        if ($addedAdjustmentType) {
            Schema::table('pricing_rules', function (Blueprint $table) {
                $table->string('adjustment_type', 32)
                    ->default('increase_fixed')
                    ->after('amount_type');
            });

            DB::table('pricing_rules')
                ->where('amount_type', 'fixed')
                ->update(['adjustment_type' => 'fixed_price']);
        }

        if (! Schema::hasColumn('pricing_rules', 'is_special')) {
            Schema::table('pricing_rules', function (Blueprint $table) {
                $table->boolean('is_special')->nullable()->after('adjustment_type');
            });
        }

        if (! Schema::hasColumn('pricing_rules', 'valid_from')) {
            Schema::table('pricing_rules', function (Blueprint $table) {
                $table->date('valid_from')->nullable()->after('is_special');
            });
        }

        if (! Schema::hasColumn('pricing_rules', 'valid_until')) {
            Schema::table('pricing_rules', function (Blueprint $table) {
                $table->date('valid_until')->nullable()->after('valid_from');
            });
        }

        if (! Schema::hasTable('pricing_base_prices')) {
            Schema::create('pricing_base_prices', function (Blueprint $table) {
                $table->id();
                $table->string('seat_type', 20)->unique();
                $table->decimal('amount', 10, 2);
                $table->timestamps();
            });
        }

        DB::table('pricing_base_prices')->insertOrIgnore([
            [
                'seat_type' => 'standard',
                'amount' => 80000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'seat_type' => 'vip',
                'amount' => 100000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'seat_type' => 'couple',
                'amount' => 160000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        // Intentionally preserve configured prices and additive columns on rollback.
    }
};
