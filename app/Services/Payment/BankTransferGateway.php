<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Models\PaymentRefund;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chuyển khoản ngân hàng bằng mã VietQR: tiền vào thẳng tài khoản của rạp.
 *
 * - Khách quét mã trên trang của chính website (không chuyển sang trang ngoài).
 * - Xác nhận tiền vào theo hai cách:
 *   1. Tự động: dịch vụ báo số dư SePay gọi POST /payment/webhook/vietqr với header
 *      "Authorization: Apikey <VIETQR_WEBHOOK_KEY>" mỗi khi tài khoản có tiền vào.
 *   2. Bằng tay: nhân viên xem ứng dụng ngân hàng rồi bấm "Đã nhận tiền"
 *      (PaymentService::confirmBankTransfer).
 * - Không có API hỏi trạng thái hay hoàn tiền: hoàn tiền do rạp tự chuyển lại cho khách.
 */
class BankTransferGateway implements PaymentGateway
{
    public const NAME = 'vietqr';

    public function name(): string
    {
        return self::NAME;
    }

    public function createPaymentUrl(Payment $payment): string
    {
        return route('payment.vietqr.show', $payment);
    }

    /** Nội dung chuyển khoản: mã giao dịch bỏ dấu gạch (một số ngân hàng tự xóa ký tự đặc biệt). */
    public static function transferContent(Payment $payment): string
    {
        return self::compact($payment->order_ref);
    }

    public function qrPayload(Payment $payment): string
    {
        return VietQrPayload::build(
            (string) $this->config('bank_bin'),
            (string) $this->config('account_no'),
            (int) round((float) $payment->amount),
            self::transferContent($payment),
        );
    }

    public function qrSvg(Payment $payment): string
    {
        return Builder::create()
            ->writer(new SvgWriter)
            ->data($this->qrPayload($payment))
            ->size(280)
            ->margin(10)
            ->build()
            ->getString();
    }

    /** @return array{bank_name: string, account_no: string, account_name: string} */
    public function account(): array
    {
        return [
            'bank_name' => (string) ($this->config('bank_name') ?: 'Ngân hàng'),
            'account_no' => (string) $this->config('account_no'),
            'account_name' => (string) $this->config('account_name'),
        ];
    }

    /**
     * Webhook của SePay. Dữ liệu mẫu:
     * {"id":92704,"gateway":"BIDV","accountNumber":"0123","content":"YF12ABCDEFGHIJ chuyen tien",
     *  "transferType":"in","transferAmount":100000,"referenceCode":"FT123", ...}
     */
    public function verifyCallback(array $payload): array
    {
        $key = (string) $this->config('webhook_key');
        $header = (string) request()?->header('Authorization', '');
        $accountNo = (string) ($payload['accountNumber'] ?? '');

        $signatureValid = $key !== ''
            && hash_equals('apikey ' . strtolower($key), strtolower(trim($header)))
            && ($payload['transferType'] ?? null) === 'in'
            && ($accountNo === '' || $accountNo === (string) $this->config('account_no'));

        $payment = $this->findPaymentByContent((string) ($payload['content'] ?? '') . ' ' . (string) ($payload['description'] ?? ''));

        return [
            'signature_valid' => $signatureValid,
            'status' => Payment::STATUS_SUCCEEDED,
            'order_ref' => $payment?->order_ref,
            'transaction_code' => (string) ($payload['referenceCode'] ?? '') !== ''
                ? (string) $payload['referenceCode']
                : (isset($payload['id']) ? 'SEPAY-' . $payload['id'] : null),
            'amount' => isset($payload['transferAmount']) ? (float) $payload['transferAmount'] : null,
            'message' => 'Tiền chuyển khoản vào tài khoản',
        ];
    }

    /** Không có API hỏi ngân hàng: giao dịch vẫn chờ cho tới khi có tiền vào hoặc nhân viên xác nhận. */
    public function queryTransaction(Payment $payment): array
    {
        return [
            'signature_valid' => true,
            'status' => Payment::STATUS_PENDING,
            'order_ref' => $payment->order_ref,
            'transaction_code' => null,
            'amount' => (float) $payment->amount,
            'message' => 'Chưa thấy tiền chuyển khoản',
            'raw' => ['order_ref' => $payment->order_ref, 'status' => 'pending'],
        ];
    }

    /** Hoàn tiền chuyển khoản: hủy vé trên hệ thống, rạp tự chuyển trả tiền cho khách. */
    public function refund(Payment $payment, PaymentRefund $refund): array
    {
        return [
            'signature_valid' => true,
            'status' => PaymentRefund::STATUS_AWAITING_TRANSFER,
            'gateway_refund_id' => 'HOANTAY-' . strtoupper(Str::random(8)),
            'message' => 'Rạp tự chuyển trả tiền cho khách',
            'raw' => ['order_ref' => $payment->order_ref, 'refund_id' => $refund->id, 'manual' => true],
        ];
    }

    /** SePay chỉ cần HTTP 200 với {"success": true}. */
    public function webhookResponse(?string $outcome): Response
    {
        return response()->json(['success' => true]);
    }

    private function findPaymentByContent(string $content): ?Payment
    {
        $normalized = self::compact($content);
        if ($normalized === '') {
            return null;
        }

        // Tìm trong các giao dịch chuyển khoản gần đây (kể cả đã hết hạn, để ghi nhận tiền về muộn).
        return Payment::query()
            ->where('gateway', self::NAME)
            ->where('created_at', '>=', now()->subDays(7))
            ->latest('id')
            ->limit(1000)
            ->get(['id', 'order_ref'])
            ->first(fn (Payment $payment) => str_contains($normalized, self::compact($payment->order_ref)));
    }

    private static function compact(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    private function config(string $key): mixed
    {
        return config('payment.gateways.' . self::NAME . '.' . $key);
    }
}
