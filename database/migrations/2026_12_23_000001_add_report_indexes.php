<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chỉ mục cho trang tổng quan và báo cáo: sau vài năm dữ liệu (hơn 100 nghìn đơn),
 * các truy vấn lọc theo ngày thanh toán / ngày tạo phải đọc cả bảng, trang tổng quan mất 4-6 giây.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['payment_status', 'paid_at'], 'bookings_payment_status_paid_at_index');
            $table->index('paid_at', 'bookings_paid_at_index');
            $table->index('created_at', 'bookings_created_at_index');
        });
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->index('proof_extra_collected_at', 'booking_seats_proof_extra_collected_at_index');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'payments_status_created_at_index');
        });
        Schema::table('concession_orders', function (Blueprint $table) {
            $table->index(['status', 'paid_at'], 'concession_orders_status_paid_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_payment_status_paid_at_index');
            $table->dropIndex('bookings_paid_at_index');
            $table->dropIndex('bookings_created_at_index');
        });
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropIndex('booking_seats_proof_extra_collected_at_index');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_status_created_at_index');
        });
        Schema::table('concession_orders', function (Blueprint $table) {
            $table->dropIndex('concession_orders_status_paid_at_index');
        });
    }
};
