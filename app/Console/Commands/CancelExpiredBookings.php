<?php

namespace App\Console\Commands;

use App\Models\Booking;
use Illuminate\Console\Command;

class CancelExpiredBookings extends Command
{
    protected $signature = 'bookings:cancel-expired';
    protected $description = 'Tự động hủy đơn thất bại hoặc quá hạn thanh toán';

    public function handle(): int
    {
        $failed = Booking::where(function ($query) {
            $query->where('status', 'pending')
                ->orWhere('payment_status', 'failed');
        })
            ->where(function ($query) {
                $query->where(function ($pending) {
                    $pending->where('status', 'pending')
                        ->whereNotNull('hold_expires_at')
                        ->where('hold_expires_at', '<=', now());
                })->orWhere('payment_status', 'failed');
            })
            ->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'ticket_status' => 'cancelled',
            ]);

        $this->info("Đã hủy {$failed} đơn.");

        return self::SUCCESS;
    }
}
