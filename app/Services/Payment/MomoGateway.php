<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRefund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * MoMo Payment Gateway API v2 (one-time payment: captureWallet / payWithATM).
 * Chữ ký HMAC-SHA256 trên chuỗi "key=value" nối bằng "&" theo thứ tự tài liệu MoMo.
 * Kết quả cuối cùng lấy từ IPN (POST JSON) hoặc redirectUrl; cả hai cùng định dạng chữ ký.
 */
class MomoGateway implements PaymentGateway
{
    private const CALLBACK_FIELDS = [
        'accessKey', 'amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType',
        'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId',
    ];

    public function name(): string
    {
        return 'momo';
    }

    public function createPaymentUrl(Payment $payment): string
    {
        $body = [
            'partnerCode' => $this->config('partner_code'),
            'requestId' => (string) Str::uuid(),
            'amount' => (int) round((float) $payment->amount),
            'orderId' => $payment->order_ref,
            'orderInfo' => 'Thanh toan YUNFLIMS ' . $payment->order_ref,
            'redirectUrl' => route('payment.return', ['gateway' => 'momo']),
            'ipnUrl' => route('payment.webhook', ['gateway' => 'momo']),
            'requestType' => $payment->method === 'momo_atm' ? 'payWithATM' : 'captureWallet',
            'extraData' => '',
            'lang' => 'vi',
            // Link thanh toán hết hạn cùng lúc với giữ ghế (phút, không nằm trong chuỗi ký).
            'orderExpireTime' => max(1, (int) ceil(now()->diffInSeconds($payment->expiresAt(), false) / 60)),
        ];
        $body['signature'] = $this->signFields($body, [
            'accessKey', 'amount', 'extraData', 'ipnUrl', 'orderId', 'orderInfo',
            'partnerCode', 'redirectUrl', 'requestId', 'requestType',
        ]);

        $response = $this->post('/v2/gateway/api/create', $body);
        if (($response['resultCode'] ?? null) !== 0 || empty($response['payUrl'])) {
            throw new RuntimeException('MoMo từ chối tạo giao dịch: ' . ($response['message'] ?? 'không phản hồi') . '.');
        }

        return (string) $response['payUrl'];
    }

    public function verifyCallback(array $payload): array
    {
        $signature = strtolower((string) ($payload['signature'] ?? ''));
        $signatureValid = $signature !== ''
            && $this->isConfigured()
            && ($payload['partnerCode'] ?? null) === config('payment.gateways.momo.partner_code')
            && hash_equals($this->signFields($payload, self::CALLBACK_FIELDS), $signature);

        return [
            'signature_valid' => $signatureValid,
            'status' => $this->statusFrom($payload['resultCode'] ?? null),
            'order_ref' => isset($payload['orderId']) ? (string) $payload['orderId'] : null,
            'transaction_code' => ! empty($payload['transId']) ? (string) $payload['transId'] : null,
            'amount' => isset($payload['amount']) ? (float) $payload['amount'] : null,
            'message' => 'MoMo resultCode ' . ($payload['resultCode'] ?? '') . ': ' . ($payload['message'] ?? ''),
        ];
    }

    public function queryTransaction(Payment $payment): array
    {
        $body = [
            'partnerCode' => $this->config('partner_code'),
            'requestId' => (string) Str::uuid(),
            'orderId' => $payment->order_ref,
            'lang' => 'vi',
        ];
        $body['signature'] = $this->signFields($body, ['accessKey', 'orderId', 'partnerCode', 'requestId']);

        $response = $this->post('/v2/gateway/api/query', $body);
        if ($response === null) {
            return [
                'signature_valid' => false,
                'status' => Payment::STATUS_PENDING,
                'order_ref' => $payment->order_ref,
                'transaction_code' => null,
                'amount' => null,
                'message' => 'MoMo query không phản hồi',
                'raw' => [],
            ];
        }

        // Phản hồi đến trực tiếp từ máy chủ MoMo qua HTTPS do hệ thống chủ động gọi,
        // nên chỉ cần đối chiếu đúng merchant và đúng mã đơn.
        $trusted = ($response['partnerCode'] ?? null) === $body['partnerCode']
            && ($response['orderId'] ?? null) === $payment->order_ref;

        return [
            'signature_valid' => $trusted,
            'status' => $this->statusFrom($response['resultCode'] ?? null),
            'order_ref' => $payment->order_ref,
            'transaction_code' => ! empty($response['transId']) ? (string) $response['transId'] : null,
            'amount' => isset($response['amount']) ? (float) $response['amount'] : null,
            'message' => 'MoMo query resultCode ' . ($response['resultCode'] ?? ''),
            'raw' => $response,
        ];
    }

    public function refund(Payment $payment, PaymentRefund $refund): array
    {
        $body = [
            'partnerCode' => $this->config('partner_code'),
            'orderId' => 'RF' . $refund->id . '-' . strtoupper(Str::random(8)),
            'requestId' => (string) Str::uuid(),
            'amount' => (int) round((float) $refund->amount),
            'transId' => (int) $payment->transaction_code,
            'lang' => 'vi',
            'description' => 'Hoan tien ' . $payment->order_ref,
        ];
        $body['signature'] = $this->signFields($body, [
            'accessKey', 'amount', 'description', 'orderId', 'partnerCode', 'requestId', 'transId',
        ]);

        $response = $this->post('/v2/gateway/api/refund', $body);
        if ($response === null) {
            return [
                'signature_valid' => false,
                'status' => PaymentRefund::STATUS_FAILED,
                'gateway_refund_id' => null,
                'message' => 'MoMo refund không phản hồi',
                'raw' => [],
            ];
        }

        return [
            'signature_valid' => ($response['partnerCode'] ?? null) === $body['partnerCode'],
            'status' => ($response['resultCode'] ?? null) === 0
                ? PaymentRefund::STATUS_SUCCEEDED
                : PaymentRefund::STATUS_FAILED,
            'gateway_refund_id' => isset($response['transId']) ? (string) $response['transId'] : null,
            'message' => 'MoMo refund resultCode ' . ($response['resultCode'] ?? '') . ': ' . ($response['message'] ?? ''),
            'raw' => $response,
        ];
    }

    /** MoMo yêu cầu IPN được phản hồi HTTP 204 trong thời gian ngắn. */
    public function webhookResponse(?string $outcome): Response
    {
        return response()->noContent();
    }

    /** Ký một payload callback (dùng cho kiểm thử và công cụ đối soát). */
    public function signCallback(array $payload): string
    {
        return $this->signFields($payload, self::CALLBACK_FIELDS);
    }

    private function statusFrom(mixed $resultCode): string
    {
        if ($resultCode === null || $resultCode === '') {
            return Payment::STATUS_PENDING;
        }

        return match ((int) $resultCode) {
            0, 9000 => Payment::STATUS_SUCCEEDED,
            1000, 7000, 7002 => Payment::STATUS_PENDING,
            1005, 1006 => Payment::STATUS_TIMEOUT,
            default => Payment::STATUS_FAILED,
        };
    }

    private function signFields(array $data, array $fields): string
    {
        $data['accessKey'] = $this->config('access_key');
        $raw = implode('&', array_map(
            fn ($field) => $field . '=' . (is_bool($data[$field] ?? null)
                ? ($data[$field] ? 'true' : 'false')
                : (string) ($data[$field] ?? '')),
            $fields
        ));

        return hash_hmac('sha256', $raw, $this->config('secret_key'));
    }

    private function post(string $path, array $body): ?array
    {
        try {
            // Máy chủ thử của MoMo hay chậm hoặc rớt kết nối: chờ lâu hơn và thử lại khi chưa
            // kết nối được (chưa gửi được yêu cầu nên thử lại không tạo trùng giao dịch).
            $response = Http::acceptJson()->asJson()
                ->connectTimeout(10)
                ->timeout(max(10, (int) config('payment.gateways.momo.timeout', 40)))
                ->retry(3, 800, fn ($exception) => $exception instanceof ConnectionException
                    && ! str_contains(strtolower($exception->getMessage()), 'operation timed out after'), throw: false)
                ->post(rtrim($this->config('endpoint'), '/') . $path, $body)
                ->json();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return is_array($response) ? $response : null;
    }

    private function isConfigured(): bool
    {
        return (string) config('payment.gateways.momo.secret_key') !== ''
            && (string) config('payment.gateways.momo.access_key') !== '';
    }

    private function config(string $key): string
    {
        $value = (string) config('payment.gateways.momo.' . $key);
        if ($value === '') {
            throw new RuntimeException('MoMo chưa được cấu hình ' . $key . '.');
        }

        return $value;
    }
}
