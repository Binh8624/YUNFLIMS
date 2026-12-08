<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name', 120);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'sqlite') {
            // SQLite không hỗ trợ ALTER ... MODIFY nên phải dựng lại bảng
            // để nới lỏng CHECK constraint cho phép day_type = 'holiday'.
            $this->rebuildPricingRulesForHoliday();

            return;
        }

        DB::statement("
            ALTER TABLE pricing_rules
            MODIFY day_type ENUM('any', 'weekday', 'weekend', 'holiday')
            NOT NULL DEFAULT 'any'
        ");
    }

    private function rebuildPricingRulesForHoliday(): void
    {
        $createSql = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'pricing_rules'"
        )?->sql;

        if (! is_string($createSql) || str_contains($createSql, "'holiday'")) {
            return;
        }

        $newSql = preg_replace(
            '/check\s*\(\s*"day_type"\s+in\s*\(([^)]*)\)\s*\)/i',
            'check ("day_type" in ($1, \'holiday\'))',
            $createSql,
            1
        );

        if (! is_string($newSql) || $newSql === $createSql) {
            return;
        }

        DB::statement('ALTER TABLE pricing_rules RENAME TO pricing_rules__legacy');
        DB::statement($newSql);
        DB::statement('INSERT INTO pricing_rules SELECT * FROM pricing_rules__legacy');
        DB::statement('DROP TABLE pricing_rules__legacy');
    }

    public function down(): void
    {
        DB::table('pricing_rules')
            ->where('day_type', 'holiday')
            ->update(['day_type' => 'any']);

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("
                ALTER TABLE pricing_rules
                MODIFY day_type ENUM('any', 'weekday', 'weekend')
                NOT NULL DEFAULT 'any'
            ");
        }

        Schema::dropIfExists('pricing_holidays');
    }
};