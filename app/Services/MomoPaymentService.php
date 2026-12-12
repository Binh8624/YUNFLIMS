<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;

class MomoPaymentService
{
    public function createPayment(array $order): string
    {
        $config = $this->configuration();
        $payload = [
            'partnerCode' => $config['partner_code'],
            'requestId' => $order['request_id'],
            'amount' => (string) $order['amount'],
            'orderId' => $order['order_id'],
            'orderInfo' => $order['order_info'],
            'redirectUrl' => $order['redirect_url'],
            'ipnUrl' => $order['ipn_url'],
            'requestType' => $config['request_type'],
            'extraData' => '',
            'lang' => 'vi',
            'autoCapture' => true,
        ];
        $payload['signature'] = $this->sign(
            $this->createSignaturePayload($payload, $config['access_key']),
            $config['secret_key']
        );

        /** @var Response $response */
        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(15)
                ->post($config['endpoint'], $payload);
        } catch (ConnectionException $exception) {
            Log::error('Không kết nối được API MoMo.', [
                'order_id' => $order['order_id'],
                'error' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'payment' => 'Không kết nối được MoMo. Vui lòng thử lại sau.',
            ]);
        }

        if (! $response->successful() || (int) $response->json('resultCode', -1) !== 0) {
            Log::error('MoMo từ chối yêu cầu tạo thanh toán.', [
                'http_status' => $response->status(),
                'result_code' => $response->json('resultCode'),
                'message' => $response->json('message'),
                'order_id' => $order['order_id'],
            ]);

            throw ValidationException::withMessages([
                'payment' => 'Không thể khởi tạo thanh toán MoMo. Vui lòng thử lại sau.',
            ]);
        }

        $payUrl = $response->json('payUrl');
        $payHost = is_string($payUrl) ? parse_url($payUrl, PHP_URL_HOST) : null;
        if (
            ! is_string($payUrl)
            || ! filter_var($payUrl, FILTER_VALIDATE_URL)
            || parse_url($payUrl, PHP_URL_SCHEME) !== 'https'
            || ! is_string($payHost)
            || ! preg_match('/(^|\.)momo\.vn$/i', $payHost)
        ) {
            Log::error('Phản hồi MoMo không có URL thanh toán hợp lệ.', [
                'order_id' => $order['order_id'],
            ]);

            throw ValidationException::withMessages([
                'payment' => 'MoMo trả về liên kết thanh toán không hợp lệ. Vui lòng thử lại.',
            ]);
        }

        return $payUrl;
    }

    public function verifiesIpn(array $payload): bool
    {
        $secretKey = (string) config('services.momo.secret_key');
        if ($secretKey === '' || ! isset($payload['signature']) || ! is_string($payload['signature'])) {
            return false;
        }

        return hash_equals(
            $this->sign($this->ipnSignaturePayload($payload), $secretKey),
            $payload['signature']
        );
    }

    public function isConfigured(): bool
    {
        foreach (['partner_code', 'access_key', 'secret_key', 'endpoint'] as $key) {
            if (trim((string) config('services.momo.'.$key)) === '') {
                return false;
            }
        }

        return true;
    }

    private function configuration(): array
    {
        if (! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => 'MoMo chưa được cấu hình. Vui lòng bổ sung thông tin merchant trong tệp môi trường.',
            ]);
        }

        return [
            'partner_code' => config('services.momo.partner_code'),
            'access_key' => config('services.momo.access_key'),
            'secret_key' => config('services.momo.secret_key'),
            'endpoint' => config('services.momo.endpoint'),
            'request_type' => config('services.momo.request_type', 'captureWallet'),
        ];
    }

    private function createSignaturePayload(array $payload, string $accessKey): string
    {
        return implode('&', [
            'accessKey='.$accessKey,
            'amount='.$payload['amount'],
            'extraData='.$payload['extraData'],
            'ipnUrl='.$payload['ipnUrl'],
            'orderId='.$payload['orderId'],
            'orderInfo='.$payload['orderInfo'],
            'partnerCode='.$payload['partnerCode'],
            'redirectUrl='.$payload['redirectUrl'],
            'requestId='.$payload['requestId'],
            'requestType='.$payload['requestType'],
        ]);
    }

    private function ipnSignaturePayload(array $payload): string
    {
        return implode('&', [
            'accessKey='.($payload['accessKey'] ?? ''),
            'amount='.($payload['amount'] ?? ''),
            'extraData='.($payload['extraData'] ?? ''),
            'message='.($payload['message'] ?? ''),
            'orderId='.($payload['orderId'] ?? ''),
            'orderInfo='.($payload['orderInfo'] ?? ''),
            'orderType='.($payload['orderType'] ?? ''),
            'partnerCode='.($payload['partnerCode'] ?? ''),
            'payType='.($payload['payType'] ?? ''),
            'requestId='.($payload['requestId'] ?? ''),
            'responseTime='.($payload['responseTime'] ?? ''),
            'resultCode='.($payload['resultCode'] ?? ''),
            'transId='.($payload['transId'] ?? ''),
        ]);
    }

    private function sign(string $payload, string $secretKey): string
    {
        return hash_hmac('sha256', $payload, $secretKey);
    }
}
