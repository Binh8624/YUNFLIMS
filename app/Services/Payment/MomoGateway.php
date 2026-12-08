<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MomoGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'momo';
    }

    public function createPaymentUrl(Payment $payment): string
    {
        $payment->loadMissing('booking');

        $storedUrl = $payment->gateway_response['pay_url'] ?? null;
        if (is_string($storedUrl) && $storedUrl !== '') {
            return $storedUrl;
        }

        $requestId = $payment->order_ref . '-' . now()->format('YmdHis');
        $orderId = $payment->order_ref;
        $amount = (string) (int) round((float) $payment->amount);
        $orderInfo = 'Thanh toan ve YUNFLIMS ' . $payment->booking->booking_code;
        $redirectUrl = route('payment.return', ['gateway' => 'momo']);
        $ipnUrl = route('payment.webhook', ['gateway' => 'momo']);
        $extraData = base64_encode((string) json_encode(['booking_id' => $payment->booking_id]));
        $requestType = $this->requestType($payment->method);

        $rawSignature = 'accessKey=' . $this->config('access_key')
            . '&amount=' . $amount
            . '&extraData=' . $extraData
            . '&ipnUrl=' . $ipnUrl
            . '&orderId=' . $orderId
            . '&orderInfo=' . $orderInfo
            . '&partnerCode=' . $this->config('partner_code')
            . '&redirectUrl=' . $redirectUrl
            . '&requestId=' . $requestId
            . '&requestType=' . $requestType;

        $payload = [
            'partnerCode' => $this->config('partner_code'),
            'partnerName' => $this->config('partner_name'),
            'storeId' => $this->config('store_id'),
            'requestId' => $requestId,
            'amount' => $amount,
            'orderId' => $orderId,
            'orderInfo' => $orderInfo,
            'redirectUrl' => $redirectUrl,
            'ipnUrl' => $ipnUrl,
            'lang' => 'vi',
            'requestType' => $requestType,
            'extraData' => $extraData,
            'signature' => $this->hash($rawSignature),
        ];

        $response = Http::timeout(20)->acceptJson()->asJson()->post($this->config('endpoint'), $payload);

        if (! $response->successful()) {
            throw new RuntimeException('MoMo không phản hồi hợp lệ (HTTP ' . $response->status() . ').');
        }

        $data = $response->json();
        if (! is_array($data) || (int) ($data['resultCode'] ?? -1) !== 0 || empty($data['payUrl'])) {
            throw new RuntimeException('MoMo: ' . (is_array($data) ? ($data['message'] ?? 'Không tạo được giao dịch.') : 'Phản hồi không hợp lệ.'));
        }

        $payment->update([
            'gateway_response' => array_merge($payment->gateway_response ?? [], [
                'pay_url' => $data['payUrl'],
                'create_response' => $data,
            ]),
        ]);

        return (string) $data['payUrl'];
    }

    public function verifyCallback(array $payload): array
    {
        $signature = (string) ($payload['signature'] ?? '');
        $rawSignature = 'accessKey=' . $this->config('access_key')
            . '&amount=' . (string) ($payload['amount'] ?? '')
            . '&extraData=' . (string) ($payload['extraData'] ?? '')
            . '&message=' . (string) ($payload['message'] ?? '')
            . '&orderId=' . (string) ($payload['orderId'] ?? '')
            . '&orderInfo=' . (string) ($payload['orderInfo'] ?? '')
            . '&orderType=' . (string) ($payload['orderType'] ?? '')
            . '&partnerCode=' . (string) ($payload['partnerCode'] ?? '')
            . '&payType=' . (string) ($payload['payType'] ?? '')
            . '&requestId=' . (string) ($payload['requestId'] ?? '')
            . '&responseTime=' . (string) ($payload['responseTime'] ?? '')
            . '&resultCode=' . (string) ($payload['resultCode'] ?? '')
            . '&transId=' . (string) ($payload['transId'] ?? '');

        $resultCode = (int) ($payload['resultCode'] ?? -1);

        $status = match (true) {
            $resultCode === 0 => Payment::STATUS_SUCCEEDED,
            in_array($resultCode, [1000, 7000, 9000], true) => Payment::STATUS_PENDING,
            default => Payment::STATUS_FAILED,
        };

        return [
            'signature_valid' => $signature !== '' && hash_equals($this->hash($rawSignature), $signature),
            'status' => $status,
            'order_ref' => isset($payload['orderId']) ? (string) $payload['orderId'] : null,
            'transaction_code' => isset($payload['transId']) ? (string) $payload['transId'] : null,
            'amount' => isset($payload['amount']) ? (float) $payload['amount'] : null,
            'message' => 'MoMo result code ' . $resultCode,
        ];
    }

    public function queryTransaction(Payment $payment): array
    {
        $requestId = $payment->order_ref . '-Q' . now()->format('YmdHis');
        $rawSignature = 'accessKey=' . $this->config('access_key')
            . '&orderId=' . $payment->order_ref
            . '&partnerCode=' . $this->config('partner_code')
            . '&requestId=' . $requestId;

        $response = Http::timeout(20)->acceptJson()->asJson()->post($this->config('query_endpoint'), [
            'partnerCode' => $this->config('partner_code'),
            'requestId' => $requestId,
            'orderId' => $payment->order_ref,
            'lang' => 'vi',
            'signature' => $this->hash($rawSignature),
        ]);

        $data = $response->json();
        if (! is_array($data)) {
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

        $resultCode = (int) ($data['resultCode'] ?? -1);

        return [
            'signature_valid' => true,
            'status' => match (true) {
                $resultCode === 0 => Payment::STATUS_SUCCEEDED,
                in_array($resultCode, [1000, 7000, 9000], true) => Payment::STATUS_PENDING,
                default => Payment::STATUS_FAILED,
            },
            'order_ref' => isset($data['orderId']) ? (string) $data['orderId'] : $payment->order_ref,
            'transaction_code' => isset($data['transId']) ? (string) $data['transId'] : null,
            'amount' => isset($data['amount']) ? (float) $data['amount'] : null,
            'message' => 'MoMo query result code ' . $resultCode,
            'raw' => $data,
        ];
    }

    public function refund(Payment $payment, PaymentRefund $refund): array
    {
        $requestId = $payment->order_ref . '-R' . now()->format('YmdHis');
        $amount = (string) (int) round((float) $refund->amount);
        $description = $refund->reason ?: ('Hoan tien ' . $payment->order_ref);
        $transId = (string) ($payment->transaction_code ?? '');

        $rawSignature = 'accessKey=' . $this->config('access_key')
            . '&amount=' . $amount
            . '&description=' . $description
            . '&orderId=' . $payment->order_ref
            . '&partnerCode=' . $this->config('partner_code')
            . '&requestId=' . $requestId
            . '&transId=' . $transId;

        $response = Http::timeout(20)->acceptJson()->asJson()->post($this->config('refund_endpoint'), [
            'partnerCode' => $this->config('partner_code'),
            'orderId' => $payment->order_ref,
            'requestId' => $requestId,
            'amount' => $amount,
            'transId' => $transId,
            'lang' => 'vi',
            'description' => $description,
            'signature' => $this->hash($rawSignature),
        ]);

        $data = $response->json();
        if (! is_array($data)) {
            return [
                'signature_valid' => false,
                'status' => PaymentRefund::STATUS_FAILED,
                'gateway_refund_id' => null,
                'message' => 'MoMo refund không phản hồi',
                'raw' => [],
            ];
        }

        return [
            'signature_valid' => true,
            'status' => (int) ($data['resultCode'] ?? -1) === 0
                ? PaymentRefund::STATUS_SUCCEEDED
                : PaymentRefund::STATUS_FAILED,
            'gateway_refund_id' => isset($data['transId']) ? (string) $data['transId'] : null,
            'message' => 'MoMo refund result code ' . ($data['resultCode'] ?? ''),
            'raw' => $data,
        ];
    }

    private function requestType(?string $method): string
    {
        return match ($method) {
            'momo_atm' => 'payWithATM',
            'momo_cc' => 'payWithCC',
            default => 'captureWallet',
        };
    }

    private function hash(string $raw): string
    {
        return hash_hmac('sha256', $raw, $this->config('secret_key'));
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
