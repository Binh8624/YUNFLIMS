<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Đăng nhập / đăng ký bằng Google cho khách hàng.
 * - Email đã có tài khoản khách: liên kết Google vào tài khoản đó (chỉ khi Google xác nhận email).
 * - Tài khoản nhân viên/quản trị không đăng nhập bằng Google: phải dùng mật khẩu.
 * - Tài khoản mới tạo bằng Google có mật khẩu ngẫu nhiên; muốn đặt mật khẩu thì dùng "Quên mật khẩu".
 */
class GoogleAuthController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect()
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request)
    {
        abort_unless(self::enabled(), 404);
        $fail = fn (string $message) => redirect()->route('login')->withErrors(['email' => $message]);

        if ($request->filled('error')) {
            return $fail('Bạn đã hủy đăng nhập bằng Google.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            report($exception);

            return $fail('Không đăng nhập được bằng Google. Vui lòng thử lại.');
        }

        $email = Str::lower((string) $google->getEmail());
        $verified = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);
        if ($email === '' || ! $verified) {
            return $fail('Tài khoản Google chưa xác minh email nên không dùng để đăng nhập được.');
        }

        $user = User::where('google_id', $google->getId())->first()
            ?? User::where('email', $email)->first();

        if ($user && $user->isAdminStaff()) {
            return $fail('Tài khoản nhân viên/quản trị vui lòng đăng nhập bằng email và mật khẩu.');
        }
        if ($user && ! $user->is_active) {
            return $fail('Tài khoản này hiện đang bị khóa.');
        }

        if (! $user) {
            $user = User::create([
                'name' => $google->getName() ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'role' => 'customer',
                'member_tier' => 'new',
                'loyalty_points' => 0,
            ]);
            $message = 'Đã tạo tài khoản bằng Google. Chào mừng bạn đến YUNFLIMS!';
        }

        if ($user->google_id !== $google->getId()) {
            $user->forceFill(['google_id' => $google->getId()])->save();
        }
        // Google đã xác minh email này nên không cần gửi thư xác minh nữa.
        if (! $user->email_verified_at && $user->email === $email) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('home'))->with('success', $message ?? 'Đăng nhập bằng Google thành công.');
    }
}
