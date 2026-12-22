<?php

namespace App\Services\Staff;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\StaffShift;
use Carbon\CarbonInterface;

/**
 * Tổng hợp giao dịch của một nhân viên trong một ca tại một rạp,
 * chỉ từ dữ liệu thật (bookings, concession_orders, booking_seats).
 *
 * Tiền mặt dự kiến = tiền đầu ca + (vé bán tại quầy − giảm giá) + đồ ăn thu tại quầy
 *   + tiền chênh lệch thu thêm khi khách dùng sai vé ưu đãi (thu tiền mặt ở quầy vé).
 */
class ShiftSummary
{
    public const CASH_METHOD = 'cash_counter';

    public function forShift(StaffShift $shift): array
    {
        return $this->compute(
            (int) $shift->user_id,
            (int) $shift->cinema_id,
            $shift->opened_at,
            $shift->closed_at ?? now(),
            (float) $shift->opening_cash,
        );
    }

    public function compute(int $userId, int $cinemaId, CarbonInterface $from, CarbonInterface $to, float $openingCash = 0): array
    {
        $bookings = Booking::query()
            ->where('sold_by', $userId)
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->whereHas('showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId));

        $ticketGross = (float) (clone $bookings)->sum('total_amount');
        $discount = (float) (clone $bookings)->sum('discount_amount');
        $cashTickets = (float) (clone $bookings)->where('payment_method', self::CASH_METHOD)
            ->selectRaw('COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) AS net')
            ->value('net');

        $food = ConcessionOrder::query()
            ->where('paid_by', $userId)
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->where('cinema_id', $cinemaId);
        $foodRevenue = (float) (clone $food)->sum('total_amount');
        $cashFood = (float) (clone $food)->where('payment_method', self::CASH_METHOD)->sum('total_amount');

        $proofExtra = (float) BookingSeat::query()
            ->where('proof_checked_by', $userId)
            ->where('proof_status', 'rejected')
            ->whereBetween('proof_checked_at', [$from, $to])
            ->whereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId))
            ->sum('proof_extra_amount');

        $cashSales = round($cashTickets + $cashFood + $proofExtra, 2);

        return [
            'from' => $from,
            'to' => $to,
            'booking_count' => (clone $bookings)->count(),
            'ticket_count' => BookingSeat::query()->whereIn('booking_id', (clone $bookings)->select('id'))->count(),
            'ticket_revenue' => $ticketGross,
            'discount_total' => $discount,
            'food_order_count' => (clone $food)->count(),
            'food_revenue' => $foodRevenue,
            'proof_extra' => $proofExtra,
            'net_revenue' => round($ticketGross + $foodRevenue - $discount + $proofExtra, 2),
            'cash_sales' => $cashSales,
            'non_cash_sales' => round($ticketGross + $foodRevenue - $discount + $proofExtra - $cashSales, 2),
            'scan_count' => BookingSeat::query()
                ->where('checked_in_by', $userId)
                ->whereBetween('ticket_used_at', [$from, $to])
                ->whereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId))
                ->count(),
            'opening_cash' => $openingCash,
            'expected_cash' => round($openingCash + $cashSales, 2),
        ];
    }
}
