<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Đơn online phải ra quầy in vé giấy (mỗi ghế một vé) trước khi vào phòng chiếu: lưu lúc in và ai in.
 * - Vé HSSV / dưới 22 tuổi cần ảnh giấy tờ; nhân viên quầy ghi kết quả kiểm tra và tiền thu thêm nếu sai.
 * - Khách có thể lưu sẵn ảnh thẻ trong tài khoản để dùng lại.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('tickets_printed_at')->nullable()->after('ticket_used_at');
            $table->foreignId('tickets_printed_by')->nullable()->after('tickets_printed_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('booking_seats', function (Blueprint $table) {
            $table->string('proof_path')->nullable()->after('ticket_type');
            // accepted: giấy tờ đúng; rejected: sai, đã đổi sang vé người lớn và thu thêm tiền chênh lệch.
            $table->string('proof_status', 20)->nullable()->after('proof_path');
            $table->foreignId('proof_checked_by')->nullable()->after('proof_status')->constrained('users')->nullOnDelete();
            $table->timestamp('proof_checked_at')->nullable()->after('proof_checked_by');
            $table->decimal('proof_extra_amount', 12, 2)->default(0)->after('proof_checked_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('discount_proof_path')->nullable();
            $table->timestamp('discount_proof_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['discount_proof_path', 'discount_proof_uploaded_at']);
        });
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proof_checked_by');
            $table->dropColumn(['proof_path', 'proof_status', 'proof_checked_at', 'proof_extra_amount']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tickets_printed_by');
            $table->dropColumn('tickets_printed_at');
        });
    }
};
