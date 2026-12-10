<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Promotion;
use App\Services\Promotion\PromotionService;
use Illuminate\Http\Request;

/** Khách áp / gỡ mã giảm giá trên trang thanh toán. */
class BookingPromotionController extends Controller
{
    public function store(Request $request, Booking $booking, PromotionService $promotions)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $data = $request->validate(['promotion_code' => ['required', 'string', 'max:50']]);

        $discount = $promotions->apply($booking, $data['promotion_code'], $request->user(), Promotion::CHANNEL_ONLINE);

        return redirect()->route('bookings.payment', $booking)
            ->with('success', 'Đã áp dụng mã '.Promotion::normalizeCode($data['promotion_code']).', giảm '.number_format($discount, 0, ',', '.').' đ.');
    }

    public function destroy(Request $request, Booking $booking, PromotionService $promotions)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $promotions->remove($booking);

        return redirect()->route('bookings.payment', $booking)->with('success', 'Đã gỡ mã giảm giá khỏi đơn.');
    }
}
