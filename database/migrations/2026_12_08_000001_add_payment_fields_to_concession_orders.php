<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('concession_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('concession_orders', 'payment_status')) {
                $table->string('payment_status', 20)->default('pending')->after('status');
            }

            if (! Schema::hasColumn('concession_orders', 'payment_reference')) {
                $table->string('payment_reference', 255)->nullable()->after('payment_status');
            }

            if (! Schema::hasColumn('concession_orders', 'note')) {
                $table->text('note')->nullable()->after('cancellation_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('concession_orders', function (Blueprint $table) {
            $table->dropColumn(['payment_status', 'payment_reference', 'note']);
        });
    }
};
