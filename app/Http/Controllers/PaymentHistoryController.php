<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Http\Request;

/** Lịch sử giao dịch thanh toán online của khách (vé và đồ ăn). */
class PaymentHistoryController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $payments = Payment::query()
            ->where(function ($query) use ($userId) {
                $query->whereHas('booking', fn ($booking) => $booking->where('user_id', $userId))
                    ->orWhereHas('concessionOrder', fn ($order) => $order->where('user_id', $userId));
            })
            ->with(['booking.showtime.movie', 'concessionOrder', 'refunds'])
            ->latest('id')
            ->paginate(20);

        return view('payments.history', compact('payments'));
    }
}
