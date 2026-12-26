<?php

namespace App\Services\Payment;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Booking\BookingConfirmationService;
use App\Services\Booking\BookingReleaser;
use App\Services\Mail\ConfirmationMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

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
     * Cổng/thanh toán mô phỏng chỉ được phép ngoài production.
     */
    public static function mockAllowed(): bool
    {
        return ! app()->environment('production');
    }

    /** Cổng mô phỏng chỉ dành cho tài khoản nhân viên/quản trị thử hệ thống, khách hàng không bao giờ thấy. */
    public static function mockAllowedFor(?User $user): bool
    {
        return self::mockAllowed() && $user !== null && $user->isAdminStaff();
    }

    /**
     * Cổng hiển thị cho một người dùng cụ thể (trang thanh toán của khách).
     *
     * @return array<int, array{name: string, label: string, methods: array<string, string>}>
     */
    public function gatewaysFor(?User $user): array
    {
        return array_values(array_filter(
            $this->enabledGateways(),
            fn (array $gateway) => $gateway['name'] !== 'mock' || self::mockAllowedFor($user)
        ));
    }

    /**
     * Cổng đang bật VÀ đủ cấu hình bắt buộc.
     *
     * @return array<int, array{name: string, label: string, methods: array<string, string>}>
     */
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
        $this->settleBeforeSwitch(
            Payment::where('booking_id', $booking->id)->where('status', Payment::STATUS_PENDING)->latest('id')->first(),
            $gatewayName,
            $method
        );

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

            if (($lockedSeats = $lockedBooking->lockedHeldSeatCodes()) !== []) {
                throw ValidationException::withMessages([
                    'payment' => 'Ghế '.implode(', ', $lockedSeats).' vừa được rạp tạm khóa (đang sửa chữa) nên không bán được. Vui lòng hủy đơn này và chọn ghế khác.',
                ]);
            }

            $amount = $this->payableAmount($lockedBooking);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'payment' => 'Đơn này 0 đ nên không cần chuyển khoản. Hãy bấm "Xác nhận đơn 0 đ".',
                ]);
            }
            $existing = Payment::where('booking_id', $lockedBooking->id)
                ->where('status', Payment::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            return $this->reuse($existing, $gatewayName, $method, $amount)
                ?? $this->createPayment(['booking_id' => $lockedBooking->id], $gatewayName, $method, $amount, [
                    'booking_code' => $lockedBooking->booking_code,
                ]);
        }, 3);
    }

    public function initiateForConcessionOrder(ConcessionOrder $order, string $gatewayName, ?string $method = null): Payment
    {
        $this->settleBeforeSwitch(
            Payment::where('concession_order_id', $order->id)->where('status', Payment::STATUS_PENDING)->latest('id')->first(),
            $gatewayName,
            $method
        );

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
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'payment' => 'Đơn đồ ăn 0 đ không cần thanh toán.',
                ]);
            }
            $existing = Payment::where('concession_order_id', $locked->id)
                ->where('status', Payment::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            return $this->reuse($existing, $gatewayName, $method, $amount)
                ?? $this->createPayment(['concession_order_id' => $locked->id], $gatewayName, $method, $amount, [
                    'order_code' => $locked->order_code,
                ]);
        }, 3);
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
        }, 3);
    }

    /** Tổng phải trả = tiền vé + các đơn bắp nước đang chờ thanh toán cùng vé − voucher. */
    public function payableAmount(Booking $booking): float
    {
        $concessions = (float) ConcessionOrder::where('booking_id', $booking->id)
            ->where('status', 'pending')
            ->sum('total_amount');

        return round(max(0, (float) $booking->total_amount + $concessions - (float) ($booking->discount_amount ?? 0)), 2);
    }

    /**
     * Dùng lại giao dịch đang chờ nếu khách bấm lại đúng cách thanh toán cũ.
     * Đổi cách thanh toán (hoặc số tiền đổi, hoặc lần trước chưa mở được cổng) thì giao dịch cũ
     * bị thay thế: đánh dấu thất bại, không trả ghế. Nếu sau đó cổng cũ vẫn báo đã trừ tiền,
     * processEvent ghi nhận "late_success" để rạp hoàn tiền.
     */
    private function reuse(?Payment $existing, string $gatewayName, ?string $method, float $amount): ?Payment
    {
        if (! $existing) {
            return null;
        }
        if ($this->canReuse($existing, $gatewayName, $method, $amount)) {
            return $existing;
        }

        $existing->update([
            'status' => Payment::STATUS_FAILED,
            'gateway_response' => ['reason' => 'replaced', 'replaced_at' => now()->toIso8601String()],
        ]);

        return null;
    }

    private function canReuse(Payment $existing, string $gatewayName, ?string $method, float $amount): bool
    {
        return $existing->gateway === $gatewayName
            && ($method === null || $existing->method === $method)
            && abs((float) $existing->amount - $amount) <= 0.009
            // Cổng ngoài (MoMo/VNPay) không cho tạo lại cùng mã đơn: chỉ dùng lại khi đã có sẵn đường dẫn.
            && ($this->isSelfHosted($gatewayName) || ! empty(($existing->request_payload ?? [])['pay_url']));
    }

    /**
     * Trước khi thay giao dịch cũ bằng cách thanh toán khác, hỏi cổng cũ một lần
     * (ngoài khóa CSDL vì có gọi mạng) để không bỏ sót tiền khách vừa trả.
     */
    private function settleBeforeSwitch(?Payment $existing, string $gatewayName, ?string $method): void
    {
        if (! $existing || $existing->gateway === $gatewayName && ($method === null || $existing->method === $method)) {
            return;
        }
        if ($this->isSelfHosted($existing->gateway)) {
            return;
        }

        try {
            $this->reconcile($existing);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /** Cổng có trang thanh toán nằm ngay trên website (mã QR chuyển khoản, mô phỏng). */
    private function isSelfHosted(string $gatewayName): bool
    {
        return in_array($gatewayName, [BankTransferGateway::NAME, 'mock'], true);
    }

    /**
     * Đường dẫn trang thanh toán của cổng. Lưu lại để khách bấm lại không tạo trùng mã đơn
     * (MoMo từ chối mã đơn đã dùng). Nếu cổng từ chối/không phản hồi, giao dịch bị đánh dấu
     * thất bại để lần bấm sau tạo mã đơn mới.
     *
     * @throws RuntimeException
     */
    public function checkoutUrl(Payment $payment): string
    {
        $cached = ($payment->request_payload ?? [])['pay_url'] ?? null;
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $url = $this->gateway($payment->gateway)->createPaymentUrl($payment);
        } catch (RuntimeException $exception) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'gateway_response' => ['reason' => 'create_failed', 'message' => Str::limit($exception->getMessage(), 250)],
            ]);

            throw $exception;
        }

        if (! $this->isSelfHosted($payment->gateway)) {
            $payment->update(['request_payload' => ($payment->request_payload ?? []) + ['pay_url' => $url]]);
        }

        return $url;
    }

    /**
     * Nhân viên xác nhận đã thấy tiền chuyển khoản vào tài khoản rạp.
     * Đi qua cùng luồng với webhook để vẫn khớp số tiền, chống xử lý lặp và ghi nhật ký.
     */
    public function confirmBankTransfer(Payment $payment, User $staff): PaymentEvent
    {
        if ($payment->gateway !== BankTransferGateway::NAME) {
            throw ValidationException::withMessages(['payment' => 'Chỉ xác nhận tay được giao dịch chuyển khoản ngân hàng.']);
        }

        $payload = [
            'order_ref' => $payment->order_ref,
            'confirmed_by' => $staff->id,
            'confirmed_at' => now()->toIso8601String(),
        ];

        return $this->processEvent(BankTransferGateway::NAME, $payload, [
            'signature_valid' => true,
            'status' => Payment::STATUS_SUCCEEDED,
            'order_ref' => $payment->order_ref,
            'transaction_code' => 'XACNHANTAY-' . $staff->id . '-' . now()->format('YmdHis'),
            'amount' => (float) $payment->amount,
            'message' => 'Nhân viên xác nhận đã nhận tiền chuyển khoản',
        ], 'manual');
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
                    app(ManualRefunds::class)->recordUnexpectedPayment(
                        $payment,
                        'Tiền về sau khi đơn đã hết hạn, bị hủy hoặc khách đã trả bằng cách khác.'
                    );

                    return $finish(PaymentEvent::OUTCOME_LATE_SUCCESS);
                }

                return $finish(PaymentEvent::OUTCOME_ALREADY_FINAL);
            }

            if ($result['status'] === Payment::STATUS_PENDING) {
                return $finish(PaymentEvent::OUTCOME_PENDING);
            }

            $applied = true;
            if ($payment->booking_id) {
                $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
                $applied = match ($result['status']) {
                    Payment::STATUS_SUCCEEDED => $this->markSucceeded($payment, $booking, $result, $payload),
                    Payment::STATUS_FAILED, Payment::STATUS_TIMEOUT => $this->markFailed($payment, $booking, $result['status'], $payload) ?? true,
                    default => true,
                };
            } else {
                $order = ConcessionOrder::whereKey($payment->concession_order_id)->lockForUpdate()->firstOrFail();
                $applied = $this->settleConcessionPayment($payment, $order, $result, $payload);
            }

            // Tiền đã về nhưng đơn không còn nhận tiền (đã hủy, đã trả bằng cách khác): báo để trả lại khách.
            return $finish($applied ? PaymentEvent::OUTCOME_PROCESSED : PaymentEvent::OUTCOME_LATE_SUCCESS);
        }, 3);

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

    /** Trả về false khi tiền về nhưng đơn không còn nhận tiền (khi đó đã ghi vào sổ cần trả lại khách). */
    private function markSucceeded(Payment $payment, Booking $booking, array $result, array $payload): bool
    {
        $payment->update([
            'status' => Payment::STATUS_SUCCEEDED,
            'transaction_code' => $result['transaction_code'],
            'paid_at' => now(),
            'gateway_response' => $payload,
        ]);

        if ($booking->isPaid() || $booking->status !== 'pending') {
            // Đơn đã được trả bằng giao dịch khác, hoặc đã bị hủy/hết hạn trước khi tiền về:
            // không tự cấp lại ghế, ghi vào danh sách cần trả lại tiền cho khách.
            Log::warning('Thanh toán thành công cho đơn không còn chờ thanh toán, cần hoàn tiền thủ công.', [
                'payment_id' => $payment->id,
                'booking_id' => $booking->id,
            ]);
            app(ManualRefunds::class)->recordUnexpectedPayment($payment, $booking->isPaid()
                ? 'Khách trả tiền lần thứ hai cho đơn vé đã thanh toán.'
                : 'Tiền về sau khi đơn vé đã bị hủy hoặc hết hạn.');

            return false;
        }

        $this->confirmation->confirmPaid($booking, $payment->method ?? $payment->gateway, $payment->order_ref);

        return true;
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

    private function settleConcessionPayment(Payment $payment, ConcessionOrder $order, array $result, array $payload): bool
    {
        if ($result['status'] !== Payment::STATUS_SUCCEEDED) {
            // Đơn đồ ăn vẫn chờ thanh toán để khách thử lại; chỉ ghi nhận giao dịch thất bại.
            $payment->update(['status' => $result['status'], 'gateway_response' => $payload]);

            return true;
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
            app(ManualRefunds::class)->recordUnexpectedPayment($payment, $order->status === 'paid'
                ? 'Khách trả tiền lần thứ hai cho đơn đồ ăn đã thanh toán.'
                : 'Tiền về sau khi đơn đồ ăn đã bị hủy.');

            return false;
        }

        $order->update([
            'status' => 'paid',
            'paid_at' => now(),
            'payment_method' => $payment->method ?? $payment->gateway,
        ]);
        $this->mailer->queueConcessionConfirmation($order);

        return true;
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
