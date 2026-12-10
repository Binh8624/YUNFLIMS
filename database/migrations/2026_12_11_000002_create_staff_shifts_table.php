<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ca làm việc / bàn giao tiền mặt tại quầy. Bảng mới, không đụng dữ liệu cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_shifts')) {
            return;
        }

        Schema::create('staff_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('cinema_id')->constrained()->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_cash', 12, 2)->default(0);
            // Số liệu được chốt lúc đóng ca (để báo cáo sau này không đổi khi dữ liệu gốc thay đổi).
            $table->decimal('cash_sales', 12, 2)->nullable();
            $table->decimal('ticket_revenue', 12, 2)->nullable();
            $table->decimal('food_revenue', 12, 2)->nullable();
            $table->decimal('discount_total', 12, 2)->nullable();
            $table->unsignedInteger('ticket_count')->nullable();
            $table->unsignedInteger('booking_count')->nullable();
            $table->unsignedInteger('food_order_count')->nullable();
            $table->unsignedInteger('scan_count')->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('cash_difference', 12, 2)->nullable();
            $table->foreignId('handed_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'closed_at']);
            $table->index(['cinema_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_shifts');
    }
};
