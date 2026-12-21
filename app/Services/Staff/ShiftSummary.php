<?php

namespace App\Services\Staff;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\PaymentRefund;
use App\Models\StaffShift;
use Carbon\CarbonInterface;

/**
 * Tổng hợp giao dịch của một nhân viên trong một ca tại một rạp,
 * chỉ từ dữ liệu thật (bookings, concession_orders, booking_seats).
 *
 * Tiền mặt dự kiến = tiền đầu ca + (vé bán tại quầy − giảm giá) + đồ ăn thu tại quầy
 *   + tiền chênh lệch thu thêm khi khách dùng sai vé ưu đãi (thu tiền mặt ở quầy vé)
 *   − tiền mặt người này trả lại cho khách trong ca (vé, đồ ăn bị hủy).
 * Đơn bán trong ca rồi bị hoàn sau đó vẫn tính vào ca bán (tiền đã vào ngăn kéo lúc bán);
 * khoản trả lại được tính vào ca của người trả tiền.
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
            ->whereIn('payment_status', ['paid', 'refunded'])
            ->whereBetween('paid_at', [$from, $to])
            ->whereHas('showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId));

        $ticketGross = (float) (clone $bookings)->sum('total_amount');
        $discount = (float) (clone $bookings)->sum('discount_amount');
        $cashTickets = (float) (clone $bookings)->where('payment_method', self::CASH_METHOD)
            ->selectRaw('COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) AS net')
            ->value('net');

        $food = ConcessionOrder::query()
            ->where('paid_by', $userId)
            ->whereIn('status', ['paid', 'cancelled'])
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $to])
            ->where('cinema_id', $cinemaId);
        $foodRevenue = (float) (clone $food)->sum('total_amount');
        $cashFood = (float) (clone $food)->where('payment_method', self::CASH_METHOD)->sum('total_amount');

        $proofExtra = (float) BookingSeat::query()
            ->where('proof_checked_by', $userId)
            ->where('proof_status', 'rejected')
            ->whereNotNull('proof_extra_collected_at')
            ->whereBetween('proof_extra_collected_at', [$from, $to])
            ->whereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId))
            ->sum('proof_extra_amount');

        $cashSales = round($cashTickets + $cashFood + $proofExtra, 2);
        $cashRefunds = round((float) PaymentRefund::query()
            ->where('processed_by', $userId)
            ->where('method', PaymentRefund::METHOD_CASH)
            ->where('status', PaymentRefund::STATUS_SUCCEEDED)
            ->where('cinema_id', $cinemaId)
            ->whereBetween('processed_at', [$from, $to])
            ->sum('amount'), 2);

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
            'cash_refunds' => $cashRefunds,
            'non_cash_sales' => round($ticketGross + $foodRevenue - $discount + $proofExtra - $cashSales, 2),
            'scan_count' => BookingSeat::query()
                ->where('checked_in_by', $userId)
                ->whereBetween('ticket_used_at', [$from, $to])
                ->whereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId))
                ->count(),
            'opening_cash' => $openingCash,
            'expected_cash' => round($openingCash + $cashSales - $cashRefunds, 2),
        ];
    }
}
