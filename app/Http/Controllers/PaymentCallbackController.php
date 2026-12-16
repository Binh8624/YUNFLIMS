<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentCallbackController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    /**
     * Trình duyệt của khách quay về từ cổng. Kết quả vẫn được xác minh chữ ký như IPN;
     * trang chỉ hiển thị trạng thái mà hệ thống đã ghi nhận.
     */
    public function return(Request $request, string $gateway)
    {
        $this->abortUnknownGateway($gateway);
        $event = $this->payments->handleCallback($gateway, $request->all(), 'return');
        $payment = $event->payment?->fresh(['booking', 'concessionOrder']);

        $ownerId = $payment?->booking?->user_id ?? $payment?->concessionOrder?->user_id;
        if (! $payment || ! $request->user() || $request->user()->id !== $ownerId) {
            return redirect()->route('home')
                ->with('success', 'Đã ghi nhận kết quả giao dịch. Vui lòng đăng nhập để xem chi tiết.');
        }

        $target = $payment->booking
            ? redirect()->route('bookings.show', $payment->booking)
            : redirect()->route('concession-orders.show', $payment->concessionOrder);

        return match (true) {
            $payment->status === Payment::STATUS_SUCCEEDED && $event->currentOutcome === PaymentEvent::OUTCOME_LATE_SUCCESS
                => $target->withErrors(['payment' => 'Cổng báo đã trừ tiền nhưng đơn đã hết hạn giữ chỗ. Rạp sẽ liên hệ hoàn tiền; mã giao dịch: '.$payment->order_ref.'.']),
            $payment->status === Payment::STATUS_SUCCEEDED
                => $target->with('success', 'Thanh toán thành công. Đơn của bạn đã được xác nhận.'),
            $payment->status === Payment::STATUS_PENDING
                => $target->with('success', 'Giao dịch đang chờ cổng thanh toán xác nhận. Trang sẽ cập nhật khi có kết quả.'),
            $event->currentOutcome === PaymentEvent::OUTCOME_INVALID_SIGNATURE
                => $target->withErrors(['payment' => 'Không xác minh được kết quả từ cổng thanh toán. Đơn chưa được xác nhận.']),
            default => $target->withErrors(['payment' => $this->failureMessage($payment->status)]),
        };
    }

    /** IPN server-to-server từ cổng thanh toán. */
    public function webhook(Request $request, string $gateway)
    {
        $this->abortUnknownGateway($gateway);
        $event = $this->payments->handleCallback($gateway, $request->all(), 'webhook');

        return $this->payments->gateway($gateway)->webhookResponse($event->currentOutcome);
    }

    public function mockCheckout(Payment $payment)
    {
        $this->guardMock($payment);
        $payment->load(['booking.showtime.movie', 'concessionOrder']);

        return view('bookings.mock-checkout', compact('payment'));
    }

    public function mockSimulate(Request $request, Payment $payment)
    {
        $this->guardMock($payment);
        $validated = $request->validate([
            'result' => ['required', 'in:success,failed,timeout'],
        ]);

        $payload = [
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'MOCK-' . strtoupper(Str::random(10)),
            'amount' => (string) $payment->amount,
            'status' => $validated['result'],
            'nonce' => Str::random(8),
        ];
        $payload['signature'] = (new MockGateway)->sign($payload);

        $this->payments->handleCallback('mock', $payload, 'webhook');

        return redirect()->to(route('payment.return', ['gateway' => 'mock']) . '?' . http_build_query($payload));
    }

    private function failureMessage(string $status): string
    {
        return match ($status) {
            Payment::STATUS_TIMEOUT => 'Giao dịch đã hết thời gian. Nếu tài khoản đã bị trừ tiền, vui lòng liên hệ rạp kèm mã giao dịch.',
            Payment::STATUS_FAILED => 'Giao dịch không thành công hoặc đã bị hủy. Bạn có thể thử lại trong thời gian giữ chỗ.',
            default => 'Giao dịch chưa thành công. Trạng thái: ' . $status . '.',
        };
    }

    private function guardMock(Payment $payment): void
    {
        abort_unless(in_array('mock', array_column($this->payments->gatewaysFor(auth()->user()), 'name'), true), 404);
        abort_unless($payment->gateway === 'mock' && $payment->status === Payment::STATUS_PENDING, 404);
        $ownerId = $payment->booking?->user_id ?? $payment->concessionOrder?->user_id;
        abort_unless($ownerId === auth()->id(), 403);
    }

    private function abortUnknownGateway(string $gateway): void
    {
        abort_unless(in_array($gateway, array_column($this->payments->enabledGateways(), 'name'), true), 404);
    }
}
