<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bắt đầu bắt xác minh email khi đăng ký. Tài khoản đã có từ trước vẫn đặt vé bình thường,
 * nên được coi là đã xác minh.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Không hoàn tác: không biết tài khoản nào đã thật sự xác minh.
    }
};
