<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lượt 2 QA: dùng lại bảng promotions/promotion_usages có sẵn cho voucher,
 * thêm giảm giá trên đơn vé và điểm tích lũy trọn đời cho hạng thành viên.
 * Chỉ thêm cột (không xóa/đổi dữ liệu cũ); mỗi bước kiểm tra cột đã tồn tại.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            if (! Schema::hasColumn('promotions', 'movie_id')) {
                $table->foreignId('movie_id')->nullable()->after('applies_to')->constrained('movies')->nullOnDelete();
            }
            if (! Schema::hasColumn('promotions', 'concession_product_id')) {
                $table->foreignId('concession_product_id')->nullable()->after('movie_id')->constrained('concession_products')->nullOnDelete();
            }
            if (! Schema::hasColumn('promotions', 'channel')) {
                // all | online | pos
                $table->string('channel', 20)->default('all')->after('concession_product_id');
            }
            if (! Schema::hasColumn('promotions', 'min_member_tier')) {
                $table->string('min_member_tier', 20)->nullable()->after('channel');
            }
            if (! Schema::hasColumn('promotions', 'owner_user_id')) {
                // Voucher cá nhân (đổi điểm): chỉ chủ sở hữu được dùng.
                $table->foreignId('owner_user_id')->nullable()->after('min_member_tier')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('promotions', 'source')) {
                // admin | loyalty
                $table->string('source', 20)->default('admin')->after('owner_user_id');
            }
        });

        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'promotion_id')) {
                $table->foreignId('promotion_id')->nullable()->after('total_amount')->constrained('promotions')->nullOnDelete();
            }
            if (! Schema::hasColumn('bookings', 'discount_amount')) {
                $table->decimal('discount_amount', 12, 2)->default(0)->after('promotion_id');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'lifetime_points')) {
                // Hạng thành viên tính theo điểm tích lũy trọn đời, không giảm khi đổi điểm.
                $table->unsignedInteger('lifetime_points')->default(0)->after('loyalty_points');
            }
        });

        Schema::table('loyalty_point_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('loyalty_point_transactions', 'promotion_id')) {
                $table->foreignId('promotion_id')->nullable()->after('booking_id')->constrained('promotions')->nullOnDelete();
            }
        });

        // Điểm trọn đời ban đầu = tổng điểm đã cộng − đã thu hồi (theo sổ cái), tối thiểu bằng số dư hiện tại.
        DB::table('users')->update([
            'lifetime_points' => DB::raw('GREATEST(COALESCE(loyalty_points, 0), COALESCE((
                SELECT SUM(CASE WHEN t.type = \'earn\' THEN t.points WHEN t.type = \'revoke\' THEN -t.points ELSE 0 END)
                FROM loyalty_point_transactions t WHERE t.user_id = users.id
            ), 0))'),
        ]);
    }

    public function down(): void
    {
        Schema::table('loyalty_point_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('loyalty_point_transactions', 'promotion_id')) {
                $table->dropConstrainedForeignId('promotion_id');
            }
        });
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'lifetime_points')) {
                $table->dropColumn('lifetime_points');
            }
        });
        Schema::table('bookings', function (Blueprint $table) {
            if (Schema::hasColumn('bookings', 'discount_amount')) {
                $table->dropColumn('discount_amount');
            }
            if (Schema::hasColumn('bookings', 'promotion_id')) {
                $table->dropConstrainedForeignId('promotion_id');
            }
        });
        Schema::table('promotions', function (Blueprint $table) {
            foreach (['owner_user_id', 'concession_product_id', 'movie_id'] as $column) {
                if (Schema::hasColumn('promotions', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
            foreach (['channel', 'min_member_tier', 'source'] as $column) {
                if (Schema::hasColumn('promotions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
