<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header bảo mật cho mọi trang web.
 * - camera=(self): trang soát vé của nhân viên cần camera để quét QR.
 * - 'unsafe-inline' còn cần cho các script/style nội tuyến hiện có (onsubmit confirm, style trong layout).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');

        // Dev server của Vite (npm run dev) chạy ở cổng khác: chỉ cho phép khi đang chạy hot reload.
        $hot = '';
        if (Vite::isRunningHot()) {
            $origin = rtrim((string) file_get_contents(Vite::hotFile()));
            $ws = preg_replace('#^http#', 'ws', $origin);
            $hot = " {$origin} {$ws}";
        }

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "img-src 'self' data: blob: https:",
            "style-src 'self' 'unsafe-inline'{$hot}",
            "script-src 'self' 'unsafe-inline'{$hot}",
            "font-src 'self' data:",
            "connect-src 'self'{$hot}",
            "media-src 'self' blob:",
            // Khung xem đoạn giới thiệu phim (YouTube, chế độ không theo dõi).
            "frame-src 'self' https://www.youtube-nocookie.com",
            "frame-ancestors 'self'",
            "form-action 'self'".$this->gatewayOrigins(),
            "base-uri 'self'",
            "object-src 'none'",
        ]));

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /** Trình duyệt kiểm tra form-action cả khi chuyển hướng sang cổng thanh toán sau khi gửi form. */
    private function gatewayOrigins(): string
    {
        $origins = [];
        foreach (config('payment.gateways', []) as $gateway) {
            foreach (['pay_url', 'endpoint'] as $key) {
                $url = $gateway[$key] ?? null;
                if ($url && ($host = parse_url($url, PHP_URL_HOST))) {
                    $origins[] = 'https://'.$host;
                }
            }
        }
        $origins = array_unique([...$origins, 'https://payment.momo.vn', 'https://test-payment.momo.vn']);

        return ' '.implode(' ', $origins);
    }
}
