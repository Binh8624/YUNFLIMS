<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration bổ sung, không xóa dữ liệu:
 * - payments: cho phép thanh toán online cho đơn đồ ăn mua riêng (booking_id nullable + concession_order_id).
 * - payment_events: ghi kết quả xử lý từng callback/IPN để đối soát.
 * - email_logs: lịch sử gửi email xác nhận (tự động và gửi lại).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('booking_id')->nullable()->change();
            $table->foreignId('concession_order_id')
                ->nullable()
                ->after('booking_id')
                ->constrained('concession_orders')
                ->restrictOnDelete();
            $table->index(['concession_order_id', 'status']);
        });

        Schema::table('payment_events', function (Blueprint $table) {
            $table->string('outcome', 40)->nullable()->after('signature_valid');
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->string('trigger', 20)->default('auto');
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('concession_order_id')->nullable()->constrained('concession_orders')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient');
            $table->string('subject')->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'type', 'trigger']);
            $table->index(['concession_order_id', 'type', 'trigger']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');

        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropColumn('outcome');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['concession_order_id', 'status']);
            $table->dropConstrainedForeignId('concession_order_id');
        });
        // booking_id được giữ nullable khi rollback để không làm hỏng các giao dịch đồ ăn đã có.
    }
};
