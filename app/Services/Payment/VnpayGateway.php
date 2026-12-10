<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRefund;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * VNPay API 2.1.0.
 * - Tạo URL thanh toán: HMAC-SHA512 trên query string đã sắp xếp khóa.
 * - querydr/refund: POST JSON, HMAC-SHA512 trên chuỗi các trường nối bằng "|" theo thứ tự tài liệu VNPay.
 * - Mọi mốc thời gian gửi VNPay dùng giờ GMT+7.
 */
class VnpayGateway implements PaymentGateway
{
    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function name(): string
    {
        return 'vnpay';
    }

    public function createPaymentUrl(Payment $payment): string
    {
        $createDate = $this->vnTime(now());
        $payload = $payment->request_payload ?? [];
        $payload['vnp_CreateDate'] = $createDate;
        $payment->forceFill(['request_payload' => $payload])->save();

        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $this->config('tmn_code'),
            'vnp_Amount' => (int) round((float) $payment->amount * 100),
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $payment->order_ref,
            'vnp_OrderInfo' => 'Thanh toan YUNFLIMS ' . $payment->order_ref,
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => route('payment.return', ['gateway' => 'vnpay']),
            'vnp_IpAddr' => request()->ip() ?? '127.0.0.1',
            'vnp_CreateDate' => $createDate,
            'vnp_ExpireDate' => $this->vnTime($payment->expiresAt()),
        ];

        if ($payment->method === 'vnpay_qr') {
            $params['vnp_BankCode'] = 'VNPAYQR';
        }

        return $this->config('pay_url') . '?' . $this->buildQuery($params)
            . '&vnp_SecureHash=' . $this->hmac($this->buildQuery($params));
    }

    public function verifyCallback(array $payload): array
    {
        $secureHash = strtolower((string) ($payload['vnp_SecureHash'] ?? ''));
        $signed = array_filter(
            $payload,
            fn ($value, $key) => str_starts_with((string) $key, 'vnp_')
                && ! in_array($key, ['vnp_SecureHash', 'vnp_SecureHashType'], true),
            ARRAY_FILTER_USE_BOTH
        );

        $signatureValid = $secureHash !== ''
            && $this->isConfigured()
            && hash_equals($this->hmac($this->buildQuery($signed)), $secureHash);
        $responseCode = (string) ($payload['vnp_ResponseCode'] ?? '');
        $transactionStatus = (string) ($payload['vnp_TransactionStatus'] ?? '');

        return [
            'signature_valid' => $signatureValid,
            'status' => $this->statusFrom($responseCode, $transactionStatus),
            'order_ref' => isset($payload['vnp_TxnRef']) ? (string) $payload['vnp_TxnRef'] : null,
            'transaction_code' => ! empty($payload['vnp_TransactionNo']) && $payload['vnp_TransactionNo'] !== '0'
                ? (string) $payload['vnp_TransactionNo']
                : null,
            'amount' => isset($payload['vnp_Amount']) ? ((float) $payload['vnp_Amount']) / 100 : null,
            'message' => 'VNPay ResponseCode ' . $responseCode . ' / TransactionStatus ' . $transactionStatus,
        ];
    }

    public function queryTransaction(Payment $payment): array
    {
        $params = [
            'vnp_RequestId' => $this->requestId(),
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'querydr',
            'vnp_TmnCode' => $this->config('tmn_code'),
            'vnp_TxnRef' => $payment->order_ref,
            'vnp_OrderInfo' => 'Truy van giao dich ' . $payment->order_ref,
            'vnp_TransactionDate' => $this->transactionDate($payment),
            'vnp_CreateDate' => $this->vnTime(now()),
            'vnp_IpAddr' => $this->serverIp(),
        ];
        $params['vnp_SecureHash'] = $this->hmac(implode('|', [
            $params['vnp_RequestId'], $params['vnp_Version'], $params['vnp_Command'], $params['vnp_TmnCode'],
            $params['vnp_TxnRef'], $params['vnp_TransactionDate'], $params['vnp_CreateDate'],
            $params['vnp_IpAddr'], $params['vnp_OrderInfo'],
        ]));

        $response = $this->post($params);
        if ($response === null) {
            return [
                'signature_valid' => false,
                'status' => Payment::STATUS_PENDING,
                'order_ref' => $payment->order_ref,
                'transaction_code' => null,
                'amount' => null,
                'message' => 'VNPay querydr không phản hồi',
                'raw' => [],
            ];
        }

        $signatureValid = $this->verifyApiResponse($response, [
            'vnp_ResponseId', 'vnp_Command', 'vnp_ResponseCode', 'vnp_Message', 'vnp_TmnCode', 'vnp_TxnRef',
            'vnp_Amount', 'vnp_BankCode', 'vnp_PayDate', 'vnp_TransactionNo', 'vnp_TransactionType',
            'vnp_TransactionStatus', 'vnp_OrderInfo', 'vnp_PromotionCode', 'vnp_PromotionAmount',
        ]);

        // ResponseCode của querydr là kết quả của lệnh truy vấn; trạng thái giao dịch nằm ở TransactionStatus.
        $status = ($response['vnp_ResponseCode'] ?? '') === '00'
            ? $this->statusFrom('00', (string) ($response['vnp_TransactionStatus'] ?? ''))
            : Payment::STATUS_PENDING;

        return [
            'signature_valid' => $signatureValid,
            'status' => $status,
            'order_ref' => isset($response['vnp_TxnRef']) ? (string) $response['vnp_TxnRef'] : null,
            'transaction_code' => ! empty($response['vnp_TransactionNo']) ? (string) $response['vnp_TransactionNo'] : null,
            'amount' => isset($response['vnp_Amount']) ? ((float) $response['vnp_Amount']) / 100 : null,
            'message' => 'VNPay querydr ResponseCode ' . ($response['vnp_ResponseCode'] ?? ''),
            'raw' => $response,
        ];
    }

    public function refund(Payment $payment, PaymentRefund $refund): array
    {
        $fullRefund = abs((float) $refund->amount - (float) $payment->amount) < 0.01;
        $params = [
            'vnp_RequestId' => $this->requestId(),
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'refund',
            'vnp_TmnCode' => $this->config('tmn_code'),
            'vnp_TransactionType' => $fullRefund ? '02' : '03',
            'vnp_TxnRef' => $payment->order_ref,
            'vnp_Amount' => (int) round((float) $refund->amount * 100),
            'vnp_TransactionNo' => (string) ($payment->transaction_code ?? ''),
            'vnp_TransactionDate' => $this->transactionDate($payment),
            'vnp_CreateBy' => (string) (auth()->user()?->email ?? 'system'),
            'vnp_CreateDate' => $this->vnTime(now()),
            'vnp_IpAddr' => $this->serverIp(),
            'vnp_OrderInfo' => 'Hoan tien ' . $payment->order_ref,
        ];
        $params['vnp_SecureHash'] = $this->hmac(implode('|', [
            $params['vnp_RequestId'], $params['vnp_Version'], $params['vnp_Command'], $params['vnp_TmnCode'],
            $params['vnp_TransactionType'], $params['vnp_TxnRef'], $params['vnp_Amount'],
            $params['vnp_TransactionNo'], $params['vnp_TransactionDate'], $params['vnp_CreateBy'],
            $params['vnp_CreateDate'], $params['vnp_IpAddr'], $params['vnp_OrderInfo'],
        ]));

        $response = $this->post($params);
        if ($response === null) {
            return [
                'signature_valid' => false,
                'status' => PaymentRefund::STATUS_FAILED,
                'gateway_refund_id' => null,
                'message' => 'VNPay refund không phản hồi',
                'raw' => [],
            ];
        }

        $signatureValid = $this->verifyApiResponse($response, [
            'vnp_ResponseId', 'vnp_Command', 'vnp_ResponseCode', 'vnp_Message', 'vnp_TmnCode', 'vnp_TxnRef',
            'vnp_Amount', 'vnp_BankCode', 'vnp_PayDate', 'vnp_TransactionNo', 'vnp_TransactionType',
            'vnp_TransactionStatus', 'vnp_OrderInfo',
        ]);

        return [
            'signature_valid' => $signatureValid,
            'status' => ($response['vnp_ResponseCode'] ?? '') === '00'
                ? PaymentRefund::STATUS_SUCCEEDED
                : PaymentRefund::STATUS_FAILED,
            'gateway_refund_id' => isset($response['vnp_TransactionNo']) ? (string) $response['vnp_TransactionNo'] : null,
            'message' => 'VNPay refund ResponseCode ' . ($response['vnp_ResponseCode'] ?? ''),
            'raw' => $response,
        ];
    }

    /**
     * Mã phản hồi IPN theo tài liệu VNPay: 00 xác nhận, 01 không thấy đơn, 02 đơn đã xác nhận,
     * 04 sai số tiền, 97 sai chữ ký, 99 lỗi khác.
     */
    public function webhookResponse(?string $outcome): Response
    {
        [$code, $message] = match ($outcome) {
            PaymentEvent::OUTCOME_PROCESSED, PaymentEvent::OUTCOME_PENDING => ['00', 'Confirm Success'],
            PaymentEvent::OUTCOME_DUPLICATE, PaymentEvent::OUTCOME_ALREADY_FINAL,
            PaymentEvent::OUTCOME_LATE_SUCCESS => ['02', 'Order already confirmed'],
            PaymentEvent::OUTCOME_ORDER_NOT_FOUND => ['01', 'Order not found'],
            PaymentEvent::OUTCOME_INVALID_AMOUNT => ['04', 'Invalid amount'],
            PaymentEvent::OUTCOME_INVALID_SIGNATURE => ['97', 'Invalid signature'],
            default => ['99', 'Unknown error'],
        };

        return response()->json(['RspCode' => $code, 'Message' => $message]);
    }

    public function sign(array $params): string
    {
        return $this->hmac($this->buildQuery($params));
    }

    private function statusFrom(string $responseCode, string $transactionStatus): string
    {
        if ($responseCode === '24') {
            return Payment::STATUS_FAILED; // Khách hủy giao dịch.
        }
        if ($responseCode !== '00') {
            return $transactionStatus === '01' ? Payment::STATUS_PENDING : Payment::STATUS_FAILED;
        }

        return match ($transactionStatus) {
            '', '00' => Payment::STATUS_SUCCEEDED,
            '01' => Payment::STATUS_PENDING,
            default => Payment::STATUS_FAILED,
        };
    }

    private function verifyApiResponse(array $response, array $fields): bool
    {
        $secureHash = strtolower((string) ($response['vnp_SecureHash'] ?? ''));
        if ($secureHash === '') {
            return false;
        }
        $data = implode('|', array_map(fn ($field) => (string) ($response[$field] ?? ''), $fields));

        return hash_equals($this->hmac($data), $secureHash);
    }

    private function post(array $params): ?array
    {
        try {
            $response = Http::acceptJson()->asJson()->timeout(20)->post($this->config('api_url'), $params)->json();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return is_array($response) ? $response : null;
    }

    private function transactionDate(Payment $payment): string
    {
        return (string) ($payment->request_payload['vnp_CreateDate'] ?? $this->vnTime($payment->created_at));
    }

    private function vnTime(CarbonInterface $time): string
    {
        return $time->copy()->setTimezone(self::TIMEZONE)->format('YmdHis');
    }

    private function requestId(): string
    {
        return now()->format('YmdHis') . strtoupper(Str::random(6));
    }

    private function serverIp(): string
    {
        return request()->server('SERVER_ADDR') ?: (request()->ip() ?? '127.0.0.1');
    }

    private function buildQuery(array $params): string
    {
        ksort($params);

        return http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    }

    private function hmac(string $data): string
    {
        return hash_hmac('sha512', $data, $this->config('hash_secret'));
    }

    private function isConfigured(): bool
    {
        return (string) config('payment.gateways.vnpay.hash_secret') !== '';
    }

    private function config(string $key): string
    {
        $value = (string) config('payment.gateways.vnpay.' . $key);
        if ($value === '') {
            throw new RuntimeException('VNPay chưa được cấu hình ' . $key . '.');
        }

        return $value;
    }
}
