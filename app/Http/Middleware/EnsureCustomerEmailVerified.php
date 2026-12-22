<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Khách tự đăng ký phải xác minh email trước khi giữ ghế, thanh toán hay mua đồ ăn.
 * Nhân viên (tài khoản do quản trị tạo) không cần.
 */
class EnsureCustomerEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user
            || ! config('auth.require_email_verification', true)
            || $user->isAdminStaff()
            || $user->hasVerifiedEmail()) {
            return $next($request);
        }

        $message = 'Bạn cần xác minh email trước khi đặt vé. Hãy mở hộp thư và bấm liên kết chúng tôi đã gửi.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('verification.notice')->with('warning', $message);
    }
}
