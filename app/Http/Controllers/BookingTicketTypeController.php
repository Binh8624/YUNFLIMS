<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Promotion;
use App\Services\Booking\BookingReleaser;
use App\Services\Promotion\PromotionService;
use App\Services\TicketTypePricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Khách chọn loại vé (người lớn, HSSV/U22, trẻ em) cho từng ghế trên trang thanh toán. */
class BookingTicketTypeController extends Controller
{
    public function update(Request $request, Booking $booking, TicketTypePricing $pricing, BookingReleaser $releaser, PromotionService $promotions)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'ticket_types' => ['required', 'array', 'max:10'],
            'ticket_types.*' => ['required', 'string', Rule::in(array_keys(TicketTypePricing::LABELS))],
        ]);

        DB::transaction(function () use ($booking, $data, $pricing, $releaser) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $releaser->expireLockedHold($locked);

            if ($locked->status !== 'pending' || $locked->payment_status !== 'pending') {
                throw ValidationException::withMessages(['ticket_types' => 'Đơn này không còn chờ thanh toán nên không đổi được loại vé.']);
            }
            if ($releaser->hasPendingGatewayPayment($locked)) {
                throw ValidationException::withMessages(['ticket_types' => 'Bạn đã bắt đầu thanh toán online cho đơn này. Hãy hoàn tất hoặc chờ giao dịch hết hạn rồi mới đổi loại vé.']);
            }

            $pricing->applyToBooking($locked, $data['ticket_types']);
        }, 3);

        $notice = $promotions->recalculate($booking, $request->user(), Promotion::CHANNEL_ONLINE);

        return redirect()->route('bookings.payment', $booking)
            ->with('success', 'Đã cập nhật loại vé và tính lại tiền.'.($notice ? ' '.$notice : ''));
    }
}
