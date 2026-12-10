<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Models\PaymentRefund;
use Symfony\Component\HttpFoundation\Response;

interface PaymentGateway
{
    public function name(): string;

    /**
     * Tạo đường dẫn chuyển khách sang trang thanh toán của cổng.
     *
     * @throws \RuntimeException khi cổng từ chối hoặc không kết nối được.
     */
    public function createPaymentUrl(Payment $payment): string;

    /**
     * Xác minh chữ ký và chuẩn hóa dữ liệu callback (return URL hoặc IPN).
     *
     * @return array{signature_valid: bool, status: string, order_ref: ?string, transaction_code: ?string, amount: ?float, message: ?string}
     */
    public function verifyCallback(array $payload): array;

    /**
     * Truy vấn trạng thái giao dịch phía cổng (server-to-server) để đối soát webhook thất lạc.
     *
     * @return array{signature_valid: bool, status: string, order_ref: ?string, transaction_code: ?string, amount: ?float, message: ?string, raw: array}
     */
    public function queryTransaction(Payment $payment): array;

    /**
     * @return array{signature_valid: bool, status: string, gateway_refund_id: ?string, message: ?string, raw: array}
     */
    public function refund(Payment $payment, PaymentRefund $refund): array;

    /**
     * Phản hồi cho máy chủ cổng sau khi xử lý IPN, theo đúng định dạng cổng yêu cầu.
     * $outcome là một hằng PaymentEvent::OUTCOME_*.
     */
    public function webhookResponse(?string $outcome): Response;
}
