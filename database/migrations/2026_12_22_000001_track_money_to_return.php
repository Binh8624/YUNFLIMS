<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sổ "tiền cần trả lại cho khách":
 * - payment_refunds dùng chung cho vé, đơn đồ ăn mua riêng và tiền mặt tại quầy
 *   (payment_id, booking_id có thể trống; thêm concession_order_id, cách trả, người trả).
 * - staff_shifts chốt thêm tiền mặt đã trả lại cho khách trong ca.
 * - booking_seats ghi nhận đã thu khoản chênh lệch vé ưu đãi chưa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->foreignId('payment_id')->nullable()->change();
            $table->foreignId('booking_id')->nullable()->change();
            $table->foreignId('concession_order_id')->nullable()->after('booking_id')
                ->constrained('concession_orders')->restrictOnDelete();
            $table->string('method', 20)->default('gateway')->after('status');
            $table->foreignId('processed_by')->nullable()->after('processed_at')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('cinema_id')->nullable()->after('concession_order_id')
                ->constrained('cinemas')->nullOnDelete();
            $table->index(['status', 'method']);
        });

        Schema::table('staff_shifts', function (Blueprint $table) {
            $table->decimal('cash_refunds', 12, 2)->nullable()->after('cash_sales');
        });

        Schema::table('booking_seats', function (Blueprint $table) {
            $table->timestamp('proof_extra_collected_at')->nullable()->after('proof_extra_amount');
        });
    }

    public function down(): void
    {
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropColumn('proof_extra_collected_at');
        });
        Schema::table('staff_shifts', function (Blueprint $table) {
            $table->dropColumn('cash_refunds');
        });
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropIndex(['status', 'method']);
            $table->dropConstrainedForeignId('cinema_id');
            $table->dropConstrainedForeignId('processed_by');
            $table->dropColumn('method');
            $table->dropConstrainedForeignId('concession_order_id');
        });
    }
};
