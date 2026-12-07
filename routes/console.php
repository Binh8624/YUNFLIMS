<?php

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    DB::transaction(function () {
        $expiredBookingIds = Booking::query()
            ->where('status', 'pending')
            ->where(function ($query) {
                $query->whereNull('hold_expires_at')
                    ->orWhere('hold_expires_at', '<=', now());
            })
            ->lockForUpdate()
            ->pluck('id');

        if ($expiredBookingIds->isEmpty()) {
            return;
        }

        Booking::query()
            ->whereIn('id', $expiredBookingIds)
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'payment_status' => 'timeout',
                'ticket_status' => 'cancelled',
                'updated_at' => now(),
            ]);
        BookingSeat::query()
            ->whereIn('booking_id', $expiredBookingIds)
            ->update(['ticket_status' => 'cancelled']);

        ConcessionOrder::query()
            ->whereIn('booking_id', $expiredBookingIds)
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => 'Booking đã hết thời gian giữ ghế.',
                'updated_at' => now(),
            ]);
    });
})->name('expire-booking-holds')->everyMinute();
