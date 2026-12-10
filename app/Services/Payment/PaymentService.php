<?php

namespace App\Services\Payment;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Booking\BookingConfirmationService;
use App\Services\Booking\BookingReleaser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PaymentService
{
    public function __construct(
        private BookingConfirmationService $confirmation,
        private BookingReleaser $releaser,
    ) {
    }

    public function gateway(string $name): PaymentGateway
    {
        if (! in_array($name, array_column($this->enabledGateways(), 'name'), true)) {
            throw new InvalidArgumentException('Cổng thanh toán không khả dụng: ' . $name);
        }

        return match ($name) {
            'mock' => new MockGateway,
            'vnpay' => new VnpayGateway,
        };
    }

    /**
     * @return array<int, array{name: string, label: string, methods: array<string, string>}>
     */
    public function enabledGateways(): array
    {
        $gateways = [];
        foreach (config('payment.gateways', []) as $name => $gateway) {
            $enabled = (bool) ($gateway['enabled'] ?? false);
            if ($name === 'vnpay') {
                $enabled = $enabled && ! empty($gateway['tmn_code']) && ! empty($gateway['hash_secret']);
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
            if ($existing) {
                if ($existing->gateway !== $gatewayName || abs((float) $existing->amount - $amount) > 0.009) {
                    throw ValidationException::withMessages([
                        'payment' => 'Đơn đang có một giao dịch khác chờ cổng thanh toán xử lý. Vui lòng hoàn tất giao dịch đó.',
                    ]);
                }

                return $existing;
            }

            return Payment::create([
                'booking_id' => $lockedBooking->id,
                'gateway' => $gatewayName,
                'method' => $method,
                'order_ref' => 'YF' . $lockedBooking->id . '-' . strtoupper(Str::random(10)),
                'amount' => $amount,
                'currency' => 'VND',
                'status' => Payment::STATUS_PENDING,
                'idempotency_key' => (string) Str::uuid(),
                'request_payload' => [
                    'booking_code' => $lockedBooking->booking_code,
                    'initiated_at' => now()->toIso8601String(),
                ],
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

    private function processEvent(string $gatewayName, array $payload, array $result, string $source): PaymentEvent
    {
        $eventHash = hash('sha256', $gatewayName . '|' . $source . '|' . json_encode($this->canonical($payload)));

        return DB::transaction(function () use ($gatewayName, $payload, $result, $eventHash) {
            $event = PaymentEvent::where('event_hash', $eventHash)->lockForUpdate()->first();
            if (! $event) {
                $event = PaymentEvent::create([
                    'gateway' => $gatewayName,
                    'event_hash' => $eventHash,
                    'signature_valid' => $result['signature_valid'],
                    'raw_payload' => $payload,
                ]);
            }

            if ($event->processed_at !== null) {
                return $event;
            }

            $finish = function () use ($event) {
                $event->processed_at = now();
                $event->save();

                return $event;
            };

            if ($result['order_ref'] === null) {
                return $finish();
            }

            $payment = Payment::where('order_ref', $result['order_ref'])->first();
            if (! $payment) {
                return $finish();
            }
            $event->payment_id = $payment->id;
            $event->save();

            if (! $result['signature_valid']) {
                return $finish();
            }

            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($payment->status !== Payment::STATUS_PENDING) {
                return $finish();
            }

            if ($result['amount'] === null || abs($result['amount'] - (float) $payment->amount) > 0.009) {
                return $finish();
            }

            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();

            match ($result['status']) {
                Payment::STATUS_SUCCEEDED => $this->markSucceeded($payment, $booking, $result, $payload),
                Payment::STATUS_FAILED => $this->markFailed($payment, $booking, Payment::STATUS_FAILED, $payload),
                Payment::STATUS_TIMEOUT => $this->markFailed($payment, $booking, Payment::STATUS_TIMEOUT, $payload),
                default => null,
            };

            return $finish();
        });
    }

    /** Tổng phải trả = tiền vé + các đơn bắp nước đang chờ thanh toán cùng vé. */
    public function payableAmount(Booking $booking): float
    {
        $concessions = (float) ConcessionOrder::where('booking_id', $booking->id)
            ->where('status', 'pending')
            ->sum('total_amount');

        return round((float) $booking->total_amount + $concessions, 2);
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

        $this->releaser->releaseLocked($booking, ['payment_status' => $status], 'Thanh toán không thành công.');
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