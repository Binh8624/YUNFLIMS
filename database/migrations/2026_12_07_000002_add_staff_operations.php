<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cinema_user', function (Blueprint $table) {
            $table->foreignId('cinema_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['cinema_id', 'user_id']);
            $table->index(['user_id', 'cinema_id']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->uuid('pos_request_key')->nullable()->unique();
            $table->foreignId('user_id')->nullable()->change();
        });

        Schema::table('booking_seats', function (Blueprint $table) {
            $table->string('ticket_code', 40)->nullable()->unique();
            $table->string('ticket_status')->default('available');
            $table->timestamp('ticket_used_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['ticket_status', 'ticket_used_at']);
        });

        DB::table('booking_seats')->orderBy('id')->chunkById(500, function ($bookingSeats) {
            $bookings = DB::table('bookings')
                ->whereIn('id', $bookingSeats->pluck('booking_id')->unique())
                ->get(['id', 'status', 'ticket_status', 'ticket_used_at', 'checked_in_by'])
                ->keyBy('id');

            foreach ($bookingSeats as $bookingSeat) {
                $booking = $bookings->get($bookingSeat->booking_id);
                $status = $booking?->ticket_status === 'used'
                    ? 'used'
                    : ($booking?->status === 'cancelled' ? 'cancelled' : 'available');
                do {
                    $ticketCode = 'YF-T-'.strtoupper(\Illuminate\Support\Str::random(32));
                } while (DB::table('booking_seats')->where('ticket_code', $ticketCode)->exists());

                DB::table('booking_seats')
                    ->where('id', $bookingSeat->id)
                    ->update([
                        'ticket_code' => $ticketCode,
                        'ticket_status' => $status,
                        'ticket_used_at' => $status === 'used' ? $booking?->ticket_used_at : null,
                        'checked_in_by' => $status === 'used' ? $booking?->checked_in_by : null,
                    ]);
            }
        });

        Schema::table('concession_orders', function (Blueprint $table) {
            $table->foreignId('cinema_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ready_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('fulfilled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->uuid('pos_request_key')->nullable()->unique();
            $table->string('payment_method', 40)->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                "ALTER TABLE concession_orders MODIFY fulfillment_status "
                ."ENUM('pending', 'preparing', 'ready', 'completed', 'cancelled') "
                ."NOT NULL DEFAULT 'pending'"
            );
        }
    }

    public function down(): void
    {
        if (DB::table('cinema_user')->exists()) {
            throw new RuntimeException('Refusing to remove cinema assignments containing data.');
        }

        if (DB::table('bookings')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Refusing to make bookings.user_id required while walk-in bookings exist.');
        }

        if (DB::table('bookings')->where(function ($query) {
            $query->whereNotNull('sold_by')
                ->orWhereNotNull('checked_in_by')
                ->orWhereNotNull('customer_name')
                ->orWhereNotNull('customer_phone')
                ->orWhereNotNull('pos_request_key');
        })->exists()) {
            throw new RuntimeException('Refusing to remove staff audit data from bookings.');
        }

        if (DB::table('booking_seats')->where(function ($query) {
            $query->where('ticket_status', '<>', 'available')
                ->orWhereNotNull('ticket_used_at')
                ->orWhereNotNull('checked_in_by');
        })->exists()) {
            throw new RuntimeException('Refusing to remove issued or used individual ticket data.');
        }

        if (DB::table('concession_orders')->where(function ($query) {
            $query->whereNotNull('paid_by')
                ->orWhereNotNull('prepared_by')
                ->orWhereNotNull('ready_by')
                ->orWhereNotNull('fulfilled_by')
                ->orWhereNotNull('cancelled_by')
                ->orWhereNotNull('cinema_id')
                ->orWhereNotNull('customer_name')
                ->orWhereNotNull('customer_phone')
                ->orWhereNotNull('pos_request_key')
                ->orWhereNotNull('payment_method')
                ->orWhereNotNull('prepared_at')
                ->orWhereNotNull('ready_at')
                ->orWhereNotNull('cancelled_at')
                ->orWhereNotNull('cancellation_reason');
        })->exists()) {
            throw new RuntimeException('Refusing to remove staff audit data from concession orders.');
        }

        if (DB::table('concession_orders')->where('fulfillment_status', 'preparing')->exists()) {
            throw new RuntimeException('Refusing to remove the preparing fulfillment state while it is in use.');
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                "ALTER TABLE concession_orders MODIFY fulfillment_status "
                ."ENUM('pending', 'ready', 'completed', 'cancelled') "
                ."NOT NULL DEFAULT 'pending'"
            );
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable(false)->change();
            $table->dropForeign(['sold_by']);
            $table->dropForeign(['checked_in_by']);
            $table->dropUnique(['pos_request_key']);
            $table->dropColumn([
                'sold_by',
                'checked_in_by',
                'customer_name',
                'customer_phone',
                'pos_request_key',
            ]);
        });

        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropIndex(['ticket_status', 'ticket_used_at']);
            $table->dropUnique(['ticket_code']);
            $table->dropForeign(['checked_in_by']);
            $table->dropColumn(['ticket_code', 'ticket_status', 'ticket_used_at', 'checked_in_by']);
        });

        Schema::table('concession_orders', function (Blueprint $table) {
            $table->dropUnique(['pos_request_key']);
            $table->dropForeign(['cinema_id']);
            $table->dropForeign(['paid_by']);
            $table->dropForeign(['prepared_by']);
            $table->dropForeign(['ready_by']);
            $table->dropForeign(['fulfilled_by']);
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn([
                'cinema_id',
                'paid_by',
                'prepared_by',
                'ready_by',
                'fulfilled_by',
                'cancelled_by',
                'customer_name',
                'customer_phone',
                'pos_request_key',
                'payment_method',
                'prepared_at',
                'ready_at',
                'cancelled_at',
                'cancellation_reason',
            ]);
        });

        Schema::drop('cinema_user');
    }
};
