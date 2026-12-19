<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pricing_rules', function (Blueprint $table) {
            // Quy tắc dựng sẵn do khung "Phụ thu cuối tuần / ngày lễ" quản lý: weekend, holiday.
            $table->string('preset', 30)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('pricing_rules', function (Blueprint $table) {
            $table->dropUnique(['preset']);
            $table->dropColumn('preset');
        });
    }
};
