<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;

/**
 * Xác minh email khi khách tự đăng ký: trang nhắc, liên kết trong thư và nút gửi lại.
 */
class EmailVerificationController extends Controller
{
    public function notice(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return view('auth.verify-email', ['user' => $request->user()]);
    }

    public function verify(Request $request, int $id, string $hash)
    {
        $user = $request->user();

        if ((int) $user->getKey() !== $id || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('verification.notice')
                ->with('error', 'Liên kết xác minh không đúng với tài khoản đang đăng nhập. Hãy đăng nhập đúng tài khoản hoặc bấm gửi lại thư.');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->intended(route('home'))->with('success', 'Đã xác minh email. Bạn có thể đặt vé ngay.');
    }

    public function send(Request $request)
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return back()->with(...self::sendTo($user));
    }

    /**
     * Gửi thư xác minh; hộp thư rạp chưa cài hay mất mạng thì báo lỗi dễ hiểu thay vì trang lỗi.
     *
     * @return array{0: string, 1: string}
     */
    public static function sendTo(User $user): array
    {
        try {
            $user->sendEmailVerificationNotification();

            return ['success', 'Đã gửi thư xác minh tới '.$user->email.'. Hãy mở hộp thư (xem cả mục Thư rác) và bấm liên kết trong thư.'];
        } catch (\Throwable $exception) {
            report($exception);

            return ['error', 'Chưa gửi được thư xác minh. Vui lòng thử lại sau ít phút hoặc liên hệ rạp.'];
        }
    }
}
