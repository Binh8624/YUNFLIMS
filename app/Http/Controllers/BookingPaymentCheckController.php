<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Throwable;

/**
 * Khách tự bấm "Kiểm tra lại thanh toán": hệ thống hỏi thẳng cổng (VNPay querydr / MoMo query)
 * thay vì chờ IPN. Cần thiết khi chạy trên máy local (cổng không gọi được IPN về 127.0.0.1)
 * hoặc khi khách đóng tab trước lúc cổng chuyển về trang kết quả.
 */
class BookingPaymentCheckController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function __invoke(Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === auth()->id(), 403);

        $redirect = redirect()->route('bookings.show', $booking);
        $payment = $booking->payments()
            ->where('status', Payment::STATUS_PENDING)
            ->where('gateway', '!=', 'mock')
            ->latest('id')
            ->first();

        if (! $payment) {
            return $booking->payment_status === 'paid'
                ? $redirect->with('success', 'Đơn đã được thanh toán.')
                : $redirect->withErrors(['payment' => 'Đơn chưa có giao dịch online nào đang chờ cổng xác nhận.']);
        }

        try {
            $this->payments->reconcile($payment);
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->withErrors(['payment' => 'Chưa liên lạc được cổng thanh toán. Vui lòng thử lại sau ít phút.']);
        }

        return match ($payment->fresh()->status) {
            Payment::STATUS_SUCCEEDED => $redirect->with('success', 'Cổng đã xác nhận thanh toán. Vé của bạn đã được xác nhận.'),
            Payment::STATUS_PENDING => $redirect->with('success', 'Cổng chưa ghi nhận thanh toán cho giao dịch '.$payment->order_ref.'. Nếu bạn vừa thanh toán, vui lòng thử lại sau ít phút.'),
            default => $redirect->withErrors(['payment' => 'Cổng báo giao dịch '.$payment->order_ref.' không thành công. Bạn có thể thanh toán lại trong thời gian giữ ghế.']),
        };
    }
}
