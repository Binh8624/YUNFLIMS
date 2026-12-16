<?php

namespace App\Console\Commands;

use App\Services\Payment\PaymentService;
use Illuminate\Console\Command;

/**
 * Kiểm tra cấu hình cổng thanh toán trước khi chạy thử sandbox hoặc lên production.
 * Lệnh chỉ đọc cấu hình, không gọi ra cổng thanh toán.
 */
class CheckPaymentConfig extends Command
{
    protected $signature = 'payments:check-config';

    protected $description = 'Kiểm tra cấu hình chuyển khoản QR/VNPay/MoMo/mock và URL nhận callback';

    public function handle(PaymentService $payments): int
    {
        $problems = 0;
        $warn = function (string $message) use (&$problems) {
            $problems++;
            $this->warn('  ✗ '.$message);
        };
        $ok = fn (string $message) => $this->line('  ✓ '.$message);

        $production = app()->environment('production');
        $appUrl = (string) config('app.url');
        $this->info('Môi trường: '.app()->environment().' · APP_URL='.$appUrl);

        if (! str_starts_with($appUrl, 'https://')) {
            $production ? $warn('APP_URL phải là https:// ở production') : $this->line('  · APP_URL chưa là https (cổng sandbox cần URL public để gửi IPN)');
        }
        if (preg_match('#//(localhost|127\.0\.0\.1|[^/]+\.test)(:|/|$)#', $appUrl)) {
            $this->line('  · APP_URL là địa chỉ nội bộ: VNPay/MoMo không gọi được IPN. Dùng ngrok hoặc host thử nghiệm.');
        }

        $enabled = array_column($payments->enabledGateways(), 'name');
        foreach (config('payment.gateways', []) as $name => $gateway) {
            $this->newLine();
            $state = in_array($name, $enabled, true) ? 'đang bật' : (($gateway['enabled'] ?? false) ? 'bật trong .env nhưng chưa dùng được' : 'đang tắt');
            $this->info(strtoupper($name)." ({$state})");

            if ($name === 'mock') {
                if ($production && ($gateway['enabled'] ?? false)) {
                    $this->line('  · PAYMENT_MOCK_ENABLED=true nhưng code đã khóa cổng mô phỏng ở production. Nên đặt false.');
                }
                continue;
            }
            if (! ($gateway['enabled'] ?? false)) {
                continue;
            }
            if ($name === 'vietqr') {
                foreach (['bank_bin' => 'ngân hàng (VIETQR_BANK)', 'account_no' => 'số tài khoản (VIETQR_ACCOUNT_NO)', 'account_name' => 'tên chủ tài khoản (VIETQR_ACCOUNT_NAME)'] as $key => $label) {
                    empty($gateway[$key]) ? $warn("Thiếu {$label}") : $ok("Có {$label}: ".($key === 'bank_bin' ? ($gateway['bank_name'] ?? '').' - ' : '').$gateway[$key]);
                }
                empty($gateway['webhook_key'])
                    ? $this->line('  · Chưa có VIETQR_WEBHOOK_KEY: nhân viên xác nhận tay ở mục "Chuyển khoản" trong khu nhân viên.')
                    : $ok('Tự xác nhận qua SePay, địa chỉ nhận báo tiền vào: '.route('payment.webhook', $name));
                continue;
            }
            foreach ($gateway['required'] ?? [] as $key) {
                empty($gateway[$key]) ? $warn("Thiếu {$key}") : $ok("Có {$key}");
            }
            foreach (['pay_url', 'api_url', 'endpoint'] as $key) {
                if (! empty($gateway[$key])) {
                    $isSandbox = str_contains($gateway[$key], 'sandbox') || str_contains($gateway[$key], 'test-payment');
                    $ok("{$key}: {$gateway[$key]}".($isSandbox ? ' (sandbox)' : ' (production)'));
                    if ($production && $isSandbox) {
                        $warn("{$key} đang trỏ sandbox trong production");
                    }
                }
            }
            $ok('Return URL: '.route('payment.return', $name));
            $ok('IPN/Webhook URL: '.route('payment.webhook', $name));
        }

        if (! in_array(true, array_map(fn ($n) => $n !== 'mock', $enabled), true)) {
            $this->newLine();
            $this->line('  · Chưa có cổng thanh toán thật nào được bật.');
        }

        $this->newLine();
        $problems === 0 ? $this->info('Không phát hiện lỗi cấu hình.') : $this->error("Có {$problems} vấn đề cần xử lý.");

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
