<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('phone');
            // Ngày khách khai sinh nhật: quà chỉ tặng khi đã khai trước đủ số ngày (chống khai bừa để lấy quà).
            $table->timestamp('birth_date_set_at')->nullable()->after('birth_date');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['birth_date', 'birth_date_set_at']);
        });
    }
};
