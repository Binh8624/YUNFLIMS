<?php

namespace App\Services\Payment;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Booking\BookingConfirmationService;
use App\Services\Booking\BookingReleaser;
use App\Services\Mail\ConfirmationMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Điểm vào duy nhất cho thanh toán online: tạo giao dịch, xử lý callback/IPN
 * (xác minh chữ ký, chống xử lý lặp, khớp số tiền) và đối soát.
 * Một Payment thuộc về một đơn vé (booking_id) HOẶC một đơn đồ ăn mua riêng (concession_order_id).
 */
class PaymentService
{
    public function __construct(
        private BookingConfirmationService $confirmation,
        private BookingReleaser $releaser,
        private ConfirmationMailer $mailer,
    ) {
    }

    public function gateway(string $name): PaymentGateway
    {
        if (! in_array($name, array_column($this->enabledGateways(), 'name'), true)) {
            throw new InvalidArgumentException('Cổng thanh toán không khả dụng: ' . $name);
        }

        $driver = config("payment.gateways.{$name}.driver");
        $gateway = $driver ? app($driver) : null;
        if (! $gateway instanceof PaymentGateway) {
            throw new InvalidArgumentException('Cổng thanh toán chưa có driver hợp lệ: ' . $name);
        }

        return $gateway;
    }

    /**
     * Cổng đang bật VÀ đủ cấu hình bắt buộc.
     *
     * @return array<int, array{name: string, label: string, methods: array<string, string>}>
     */
    /**
     * Cổng/thanh toán mô phỏng chỉ được phép ngoài production.
     */
    public static function mockAllowed(): bool
    {
        return ! app()->environment('production');
    }

    public function enabledGateways(): array
    {
        $gateways = [];
        foreach (config('payment.gateways', []) as $name => $gateway) {
            $enabled = (bool) ($gateway['enabled'] ?? false);
            if ($name === 'mock' && ! self::mockAllowed()) {
                // Cổng mô phỏng không bao giờ được bật ở production, kể cả khi .env cấu hình nhầm.
                $enabled = false;
            }
            foreach ($gateway['required'] ?? [] as $key) {
                $enabled = $enabled && ! empty($gateway[$key]);
            }
            if ($enabled) {
                $gateways[] = [
                    'name' => $name,
                    'label' => $gateway['label'] ?? $name,
                    'methods' => $gateway['methods'] ?? [],
                ];
            }
        }

        return $gateways;
    }

    public function initiate(Booking $booking, string $gatewayName, ?string $method = null): Payment
    {
        return DB::transaction(function () use ($booking, $gatewayName, $method) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== 'pending' || $lockedBooking->payment_status === 'paid') {
                throw ValidationException::withMessages([
                    'payment' => 'Đơn đặt vé này không còn ở trạng thái chờ thanh toán.',
                ]);
            }

            if (! $lockedBooking->hold_expires_at || $lockedBooking->hold_expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'payment' => 'Thời gian giữ ghế đã hết. Vui lòng đặt lại ghế.',
                ]);
            }

            $amount = $this->payableAmount($lockedBooking);
            $existing = Payment::where('booking_id', $lockedBooking->id)
                ->where('status', Payment::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            return $existing
                ? $this->reuse($existing, $gatewayName, $method, $amount)
                : $this->createPayment(['booking_id' => $lockedBooking->id], $gatewayName, $method, $amount, [
                    'booking_code' => $lockedBooking->booking_code,
                ]);
        });
    }

    public function initiateForConcessionOrder(ConcessionOrder $order, string $gatewayName, ?string $method = null): Payment
    {
        return DB::transaction(function () use ($order, $gatewayName, $method) {
            $locked = ConcessionOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->booking_id !== null) {
                throw ValidationException::withMessages([
                    'payment' => 'Đơn đồ ăn này được thanh toán cùng đơn vé.',
                ]);
            }
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'payment' => 'Đơn đồ ăn không còn ở trạng thái chờ thanh toán.',
                ]);
            }

            $amount = round((float) $locked->total_amount, 2);
            $existing = Payment::where('concession_order_id', $locked->id)
                ->where('status', Payment::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            return $existing
                ? $this->reuse($existing, $gatewayName, $method, $amount)
                : $this->createPayment(['concession_order_id' => $locked->id], $gatewayName, $method, $amount, [
                    'order_code' => $locked->order_code,
                ]);
        });
    }

    public function handleCallback(string $gatewayName, array $payload, string $source): PaymentEvent
    {
        $result = $this->gateway($gatewayName)->verifyCallback($payload);

        return $this->processEvent($gatewayName, $payload, $result, $source);
    }

    public function reconcile(Payment $payment): PaymentEvent
    {
        $result = $this->gateway($payment->gateway)->queryTransaction($payment);

        return $this->processEvent($payment->gateway, $result['raw'], $result, 'reconcile');
    }

    /**
     * Giao dịch quá hạn mà cổng vẫn không trả kết quả: đánh dấu timeout và trả ghế.
     * Nếu sau đó cổng báo thành công, processEvent ghi nhận "late_success" để quản trị hoàn tiền.
     */
    public function expireStale(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== Payment::STATUS_PENDING) {
                return false;
            }

            if ($locked->booking_id) {
                $booking = Booking::whereKey($locked->booking_id)->lockForUpdate()->firstOrFail();
                $this->markFailed($locked, $booking, Payment::STATUS_TIMEOUT, ['reason' => 'stale_pending']);
            } else {
                $locked->update(['status' => Payment::STATUS_TIMEOUT]);
            }

            return true;
        });
    }

    /** Tổng phải trả = tiền vé + các đơn bắp nước đang chờ thanh toán cùng vé − voucher. */
    public function payableAmount(Booking $booking): float
    {
        $concessions = (float) ConcessionOrder::where('booking_id', $booking->id)
            ->where('status', 'pending')
            ->sum('total_amount');

        return round(max(0, (float) $booking->total_amount + $concessions - (float) ($booking->discount_amount ?? 0)), 2);
    }

    private function reuse(Payment $existing, string $gatewayName, ?string $method, float $amount): Payment
    {
        if ($existing->gateway !== $gatewayName || abs((float) $existing->amount - $amount) > 0.009) {
            throw ValidationException::withMessages([
                'payment' => 'Đơn đang có một giao dịch khác chờ cổng thanh toán xử lý. Vui lòng hoàn tất giao dịch đó hoặc chờ giao dịch hết hạn.',
            ]);
        }
        if ($method && $existing->method !== $method) {
            $existing->update(['method' => $method]);
        }

        return $existing;
    }

    private function createPayment(array $owner, string $gatewayName, ?string $method, float $amount, array $payload): Payment
    {
        $prefix = isset($owner['booking_id']) ? 'YF' . $owner['booking_id'] : 'YFF' . $owner['concession_order_id'];

        return Payment::create($owner + [
            'gateway' => $gatewayName,
            'method' => $method,
            'order_ref' => $prefix . '-' . strtoupper(Str::random(10)),
            'amount' => $amount,
            'currency' => 'VND',
            'status' => Payment::STATUS_PENDING,
            'idempotency_key' => (string) Str::uuid(),
            'request_payload' => $payload + ['initiated_at' => now()->toIso8601String()],
        ]);
    }

    private function processEvent(string $gatewayName, array $payload, array $result, string $source): PaymentEvent
    {
        $eventHash = hash('sha256', $gatewayName . '|' . $source . '|' . json_encode($this->canonical($payload)));

        $event = DB::transaction(function () use ($gatewayName, $payload, $result, $eventHash) {
            $event = PaymentEvent::where('event_hash', $eventHash)->lockForUpdate()->first();
            if ($event && $event->processed_at !== null) {
                $event->currentOutcome = PaymentEvent::OUTCOME_DUPLICATE;

                return $event;
            }
            $event ??= PaymentEvent::create([
                'gateway' => $gatewayName,
                'event_hash' => $eventHash,
                'signature_valid' => $result['signature_valid'],
                'raw_payload' => $payload,
            ]);

            $finish = function (string $outcome) use ($event) {
                $event->outcome = $outcome;
                $event->processed_at = now();
                $event->save();
                $event->currentOutcome = $outcome;

                return $event;
            };

            $payment = $result['order_ref'] !== null
                ? Payment::where('order_ref', $result['order_ref'])->where('gateway', $gatewayName)->first()
                : null;
            // Ghi liên kết để tra soát, kể cả khi chữ ký sai.
            $event->payment_id = $payment?->id;

            if (! $result['signature_valid']) {
                return $finish(PaymentEvent::OUTCOME_INVALID_SIGNATURE);
            }
            if (! $payment) {
                return $finish(PaymentEvent::OUTCOME_ORDER_NOT_FOUND);
            }

            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($result['amount'] === null || abs($result['amount'] - (float) $payment->amount) > 0.009) {
                return $finish(PaymentEvent::OUTCOME_INVALID_AMOUNT);
            }

            if ($payment->status !== Payment::STATUS_PENDING) {
                if ($result['status'] === Payment::STATUS_SUCCEEDED
                    && in_array($payment->status, [Payment::STATUS_FAILED, Payment::STATUS_TIMEOUT], true)) {
                    // Khách đã bị trừ tiền sau khi hệ thống trả ghế: ghi nhận để quản trị hoàn tiền.
                    $payment->update([
                        'status' => Payment::STATUS_SUCCEEDED,
                        'transaction_code' => $result['transaction_code'],
                        'paid_at' => now(),
                        'gateway_response' => $payload + ['late_success' => true],
                    ]);
                    Log::warning('Thanh toán thành công sau khi đơn đã hết hạn, cần hoàn tiền thủ công.', [
                        'payment_id' => $payment->id,
                        'order_ref' => $payment->order_ref,
                    ]);

                    return $finish(PaymentEvent::OUTCOME_LATE_SUCCESS);
                }

                return $finish(PaymentEvent::OUTCOME_ALREADY_FINAL);
            }

            if ($result['status'] === Payment::STATUS_PENDING) {
                return $finish(PaymentEvent::OUTCOME_PENDING);
            }

            if ($payment->booking_id) {
                $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
                match ($result['status']) {
                    Payment::STATUS_SUCCEEDED => $this->markSucceeded($payment, $booking, $result, $payload),
                    Payment::STATUS_FAILED, Payment::STATUS_TIMEOUT => $this->markFailed($payment, $booking, $result['status'], $payload),
                    default => null,
                };
            } else {
                $order = ConcessionOrder::whereKey($payment->concession_order_id)->lockForUpdate()->firstOrFail();
                $this->settleConcessionPayment($payment, $order, $result, $payload);
            }

            return $finish(PaymentEvent::OUTCOME_PROCESSED);
        });

        // Nhật ký riêng cho thanh toán (storage/logs/payments-*.log): không ghi payload/chữ ký.
        Log::channel('payments')->info('payment.event', [
            'gateway' => $gatewayName,
            'source' => $source,
            'order_ref' => $result['order_ref'] ?? null,
            'status' => $result['status'] ?? null,
            'signature_valid' => (bool) ($result['signature_valid'] ?? false),
            'outcome' => $event->currentOutcome ?? $event->outcome,
        ]);

        return $event;
    }

    private function markSucceeded(Payment $payment, Booking $booking, array $result, array $payload): void
    {
        $payment->update([
            'status' => Payment::STATUS_SUCCEEDED,
            'transaction_code' => $result['transaction_code'],
            'paid_at' => now(),
            'gateway_response' => $payload,
        ]);

        if ($booking->isPaid()) {
            return;
        }

        if ($booking->status !== 'pending') {
            // Đơn đã bị hủy/hết hạn trước khi tiền về: không tự cấp lại ghế, chuyển quản trị hoàn tiền.
            Log::warning('Thanh toán thành công cho đơn không còn chờ thanh toán, cần hoàn tiền thủ công.', [
                'payment_id' => $payment->id,
                'booking_id' => $booking->id,
            ]);

            return;
        }

        $this->confirmation->confirmPaid($booking, $payment->method ?? $payment->gateway, $payment->order_ref);
    }

    private function markFailed(Payment $payment, Booking $booking, string $status, array $payload): void
    {
        $payment->update([
            'status' => $status,
            'gateway_response' => $payload,
        ]);

        if ($booking->status !== 'pending') {
            return;
        }

        // Còn hạn giữ ghế thì cho khách thử lại cổng khác; hết hạn thì trả ghế.
        if ($booking->hold_expires_at && $booking->hold_expires_at->isFuture()) {
            return;
        }

        $this->releaser->releaseLocked($booking, ['payment_status' => $status], 'Thanh toán không thành công.');
    }

    private function settleConcessionPayment(Payment $payment, ConcessionOrder $order, array $result, array $payload): void
    {
        if ($result['status'] !== Payment::STATUS_SUCCEEDED) {
            // Đơn đồ ăn vẫn chờ thanh toán để khách thử lại; chỉ ghi nhận giao dịch thất bại.
            $payment->update(['status' => $result['status'], 'gateway_response' => $payload]);

            return;
        }

        $payment->update([
            'status' => Payment::STATUS_SUCCEEDED,
            'transaction_code' => $result['transaction_code'],
            'paid_at' => now(),
            'gateway_response' => $payload,
        ]);

        if ($order->status !== 'pending') {
            Log::warning('Thanh toán thành công cho đơn đồ ăn không còn chờ thanh toán, cần hoàn tiền thủ công.', [
                'payment_id' => $payment->id,
                'concession_order_id' => $order->id,
            ]);

            return;
        }

        $order->update([
            'status' => 'paid',
            'paid_at' => now(),
            'payment_method' => $payment->method ?? $payment->gateway,
        ]);
        $this->mailer->queueConcessionConfirmation($order);
    }

    private function canonical(array $payload): array
    {
        ksort($payload);
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->canonical($value);
            }
        }

        return $payload;
    }
}
