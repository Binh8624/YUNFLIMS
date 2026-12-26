<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Payment\BankTransferGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;

/** Trang mã QR chuyển khoản ngân hàng của khách và ô kiểm tra trạng thái tự động. */
class BankTransferController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function show(Payment $payment)
    {
        $this->guard($payment);
        $payment->load(['booking.showtime.movie', 'booking.showtime.room.cinema', 'concessionOrder']);

        if ($payment->status !== Payment::STATUS_PENDING) {
            return redirect()->to($this->doneUrl($payment));
        }

        /** @var BankTransferGateway $gateway */
        $gateway = $this->payments->gateway(BankTransferGateway::NAME);
        $expiresAt = $payment->booking?->hold_expires_at;

        return view('payments.vietqr', [
            'payment' => $payment,
            'qrSvg' => $gateway->qrSvg($payment),
            'account' => $gateway->account(),
            'content' => BankTransferGateway::transferContent($payment),
            'remainingSeconds' => $expiresAt ? max(0, now()->diffInSeconds($expiresAt, false)) : null,
            'statusUrl' => route('payment.vietqr.status', $payment),
            'doneUrl' => $this->doneUrl($payment),
            'backUrl' => $payment->booking
                ? route('bookings.payment', $payment->booking)
                : route('concession-orders.show', $payment->concessionOrder),
        ]);
    }

    /**
     * Khách chưa chuyển tiền và muốn đổi mã giảm giá / đồ ăn: bỏ mã QR cũ để tính lại tiền rồi tạo mã mới.
     * Nếu khách lỡ đã chuyển theo mã cũ, giao dịch vẫn nằm trong mục "hết hạn gần đây" của quầy để xác nhận hoặc trả lại.
     */
    public function abandon(Payment $payment)
    {
        $this->guard($payment);
        $backUrl = $payment->booking_id
            ? route('bookings.payment', $payment->booking_id)
            : route('concession-orders.show', $payment->concession_order_id);

        $closed = \Illuminate\Support\Facades\DB::transaction(function () use ($payment) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== Payment::STATUS_PENDING) {
                return false;
            }
            $locked->update(['status' => Payment::STATUS_FAILED]);

            return true;
        }, 3);

        if (! $closed) {
            return redirect()->to($this->doneUrl($payment))
                ->with('warning', 'Mã QR này không còn chờ tiền (rạp có thể đã nhận được tiền).');
        }

        return redirect()->to($backUrl)->with('success', 'Đã bỏ mã QR cũ. Bạn có thể đổi mã giảm giá hoặc đồ ăn, rồi chọn chuyển khoản lại để nhận mã QR mới với số tiền đúng.');
    }

    public function status(Payment $payment): JsonResponse
    {
        $this->guard($payment);

        return response()->json([
            'paid' => $payment->status === Payment::STATUS_SUCCEEDED,
            'waiting' => $payment->status === Payment::STATUS_PENDING,
            'redirect' => $this->doneUrl($payment),
        ]);
    }

    private function guard(Payment $payment): void
    {
        abort_unless($payment->gateway === BankTransferGateway::NAME, 404);
        $ownerId = $payment->booking?->user_id ?? $payment->concessionOrder?->user_id;
        abort_unless($ownerId !== null && $ownerId === auth()->id(), 403);
    }

    private function doneUrl(Payment $payment): string
    {
        return $payment->booking_id
            ? route('bookings.show', $payment->booking_id)
            : route('concession-orders.show', $payment->concession_order_id);
    }
}
