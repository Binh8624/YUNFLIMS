<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cinemas', function (Blueprint $table) {
            $table->text('inactive_reason')->nullable()->after('is_active');
        });

        Schema::table('showtimes', function (Blueprint $table) {
            $table->boolean('is_special')->default(false)->after('status');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('combo_details')->nullable()->after('qr_code');
        });

        Schema::table('pricing_rules', function (Blueprint $table) {
            $table->date('holiday_date')->nullable()->after('day_type');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE pricing_rules MODIFY day_type ENUM('any','weekday','weekend','holiday') NOT NULL DEFAULT 'any'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE pricing_rules MODIFY day_type ENUM('any','weekday','weekend') NOT NULL DEFAULT 'any'");
        }

        Schema::table('pricing_rules', function (Blueprint $table) {
            $table->dropColumn('holiday_date');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('combo_details');
        });
        Schema::table('showtimes', function (Blueprint $table) {
            $table->dropColumn('is_special');
        });
        Schema::table('cinemas', function (Blueprint $table) {
            $table->dropColumn('inactive_reason');
        });
    }
};
