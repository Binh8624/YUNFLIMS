<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\ConcessionOrder;
use App\Models\ConcessionOrderItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
        ]);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : now();
        $defaultStart = $to->copy()->startOfDay()->setTime(8, 0);
        $from = isset($data['from'])
            ? Carbon::parse($data['from'])
            : ($to->lessThanOrEqualTo($defaultStart) ? $defaultStart->copy()->subDay() : $defaultStart);
        if ($to->lessThanOrEqualTo($from) || $to->diffInSeconds($from) > 86400) {
            throw ValidationException::withMessages([
                'to' => 'Thời gian kết thúc phải sau thời gian bắt đầu và ca không được vượt quá 24 giờ.',
            ]);
        }

        $user = $request->user();
        $cinemaIds = $user->assignedCinemaIds();
        $cinemaId = isset($data['cinema_id']) ? (int) $data['cinema_id'] : null;
        // Nhân viên chỉ thấy giao dịch do chính mình thực hiện; quản lý thấy toàn bộ rạp được phân công.
        $ownOnly = ! $user->hasPermission('manage_reports');
        if ($cinemaId && ! $user->canAccessCinema($cinemaId)) {
            abort(403, 'Bạn không được xem báo cáo của rạp này.');
        }
        $bookingQuery = Booking::query()
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds)
                ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId)))
            ->when(
                $ownOnly,
                fn ($query) => $query->where('sold_by', $user->id)
            );
        $foodQuery = ConcessionOrder::query()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->where(function ($query) use ($cinemaIds, $cinemaId) {
                $query->whereIn('cinema_id', $cinemaIds)
                    ->orWhereHas('booking.showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds)
                        ->when($cinemaId, fn ($inner) => $inner->where('cinema_id', $cinemaId)));
            })
            ->when(
                $cinemaId,
                fn ($query) => $query->where(function ($nested) use ($cinemaId) {
                    $nested->where('cinema_id', $cinemaId)
                        ->orWhereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId));
                })
            )
            ->when(
                $ownOnly,
                fn ($query) => $query->where('paid_by', $user->id)
            );

        $ticketRevenue = (float) (clone $bookingQuery)->sum('total_amount');
        $discountTotal = (float) (clone $bookingQuery)->sum('discount_amount');
        $foodRevenue = (float) (clone $foodQuery)->sum('total_amount');
        // Doanh thu đồ ăn theo sản phẩm (từ dòng hàng thật của các đơn đã thu).
        $foodByProduct = ConcessionOrderItem::query()
            ->whereIn('concession_order_id', (clone $foodQuery)->select('id'))
            ->selectRaw('product_name, SUM(quantity) AS quantity, SUM(line_total) AS revenue')
            ->groupBy('product_name')
            ->orderByDesc('revenue')
            ->get();
        $ticketCount = BookingSeat::query()
            ->whereHas('booking', fn ($booking) => $booking
                ->where('payment_status', 'paid')
                ->whereBetween('paid_at', [$from, $to])
                ->when(
                    $ownOnly,
                    fn ($query) => $query->where('sold_by', $user->id)
                )
                ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds)
                    ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId))))
            ->count();
        $cancelledBookings = Booking::query()
            ->where('status', 'cancelled')
            ->whereBetween('updated_at', [$from, $to])
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds)
                ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId)))
            ->when(
                $ownOnly,
                fn ($query) => $query->where('sold_by', $user->id)
            )
            ->count();
        $cancelledFoodOrders = ConcessionOrder::query()
            ->where('status', 'cancelled')
            ->whereBetween('cancelled_at', [$from, $to])
            ->where(function ($query) use ($cinemaIds, $cinemaId) {
                $query->whereIn('cinema_id', $cinemaIds)
                    ->orWhereHas('booking.showtime.room', fn ($room) => $room
                        ->whereIn('cinema_id', $cinemaIds)
                        ->when($cinemaId, fn ($inner) => $inner->where('cinema_id', $cinemaId)));
            })
            ->when($cinemaId, fn ($query) => $query->where(function ($nested) use ($cinemaId) {
                $nested->where('cinema_id', $cinemaId)
                    ->orWhereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId));
            }))
            ->when(
                $ownOnly,
                fn ($query) => $query->where('cancelled_by', $user->id)
            )
            ->count();
        $sales = (clone $bookingQuery)
            ->with(['user', 'showtime.movie', 'showtime.room.cinema', 'seller'])
            ->latest('paid_at')
            ->limit(100)
            ->get();
        $foodSales = (clone $foodQuery)
            ->with(['items', 'cinema', 'booking.showtime.room.cinema', 'creator', 'paidBy'])
            ->latest('paid_at')
            ->limit(100)
            ->get();
        $checkedTickets = BookingSeat::query()
            ->where('ticket_status', 'used')
            ->whereBetween('ticket_used_at', [$from, $to])
            ->whereHas('booking.showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds)
                ->when($cinemaId, fn ($query) => $query->where('cinema_id', $cinemaId)))
            ->when(
                $ownOnly,
                fn ($query) => $query->where('checked_in_by', $user->id)
            )
            ->with(['booking.showtime.movie', 'booking.showtime.room.cinema', 'checker', 'seat'])
            ->latest('ticket_used_at')
            ->limit(100)
            ->get();
        $handedFoodOrders = ConcessionOrder::query()
            ->where('fulfillment_status', 'completed')
            ->whereBetween('fulfilled_at', [$from, $to])
            ->where(function ($query) use ($cinemaIds, $cinemaId) {
                $query->whereIn('cinema_id', $cinemaIds)
                    ->orWhereHas('booking.showtime.room', fn ($room) => $room
                        ->whereIn('cinema_id', $cinemaIds)
                        ->when($cinemaId, fn ($inner) => $inner->where('cinema_id', $cinemaId)));
            })
            ->when($cinemaId, fn ($query) => $query->where(function ($nested) use ($cinemaId) {
                $nested->where('cinema_id', $cinemaId)
                    ->orWhereHas('booking.showtime.room', fn ($room) => $room->where('cinema_id', $cinemaId));
            }))
            ->when(
                $ownOnly,
                fn ($query) => $query->where('fulfilled_by', $user->id)
            )
            ->with(['items', 'fulfilledBy', 'cinema'])
            ->latest('fulfilled_at')
            ->limit(100)
            ->get();

        $cinemas = $user->assignedCinemas()->orderBy('name')->get();

        return view('staff.reports.index', compact(
            'from',
            'to',
            'cinemaId',
            'cinemas',
            'ticketCount',
            'ticketRevenue',
            'foodRevenue',
            'discountTotal',
            'foodByProduct',
            'cancelledBookings',
            'cancelledFoodOrders',
            'sales',
            'foodSales',
            'checkedTickets',
            'handedFoodOrders'
        ));
    }
}
