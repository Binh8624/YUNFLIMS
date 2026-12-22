<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use App\Rules\PersonName;
use App\Rules\RealEmail;
use App\Rules\VietnamesePhone;

class AuthController extends Controller
{
    /** Tuổi tối thiểu của chủ tài khoản khi khai ngày sinh (dùng để tặng quà sinh nhật). */
    private const MIN_ACCOUNT_AGE = 10;

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', new PersonName],
            'email' => ['required', 'email', 'max:255', new RealEmail, 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', new VietnamesePhone],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => 'customer',
            'member_tier' => 'new',
            'loyalty_points' => 0,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        if (config('auth.require_email_verification', true)) {
            [$type, $message] = EmailVerificationController::sendTo($user);

            return redirect()->route('verification.notice')
                ->with($type, 'Đăng ký tài khoản thành công! '.$message);
        }

        return redirect()->route('home')
            ->with('success', 'Đăng ký tài khoản thành công!');
    }

    public function showLogin(Request $request)
    {
        $this->rememberReturnPage($request);

        return view('auth.login');
    }

    /**
     * Khách bấm "Đăng nhập" từ một trang cụ thể thì đăng nhập xong được đưa về đúng trang đó.
     * Chỉ nhận đường dẫn của chính trang web này, để không ai lợi dụng dẫn khách sang trang lạ.
     */
    private function rememberReturnPage(Request $request): void
    {
        $target = $request->query('redirect');
        $origin = $request->getSchemeAndHttpHost();

        if (! is_string($target) || ! str_starts_with($target, $origin.'/') || str_contains($target, '\\')) {
            return;
        }

        $request->session()->put('url.intended', $target);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            if (! Auth::user()->is_active) {
                Auth::logout();

                return back()
                    ->withErrors(['email' => 'Tài khoản này hiện đang bị khóa.'])
                    ->onlyInput('email');
            }

            $request->session()->regenerate();

            if (Auth::user()->isAdminStaff()) {
                AdminActivityLog::create([
                    'actor_id' => Auth::id(),
                    'action' => 'admin.auth.login',
                    'http_method' => 'POST',
                    'response_status' => 302,
                ]);

                return redirect()->intended(route(Auth::user()->managementHomeRoute()));
            }

            return redirect()->intended(route('home'));
        }

        return back()
            ->withErrors([
                'email' => 'Email hoặc mật khẩu không chính xác.',
            ])
            ->onlyInput('email');
    }

    public function profile()
    {
        $user = Auth::user();
        $favorites = $user->favoriteMovies()->with('format')->latest('movie_favorites.created_at')->limit(6)->get();

        return view('auth.profile', compact('user', 'favorites'));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', new PersonName],
            'email' => ['required', 'email', 'max:255', new RealEmail, Rule::unique('users', 'email')->ignore($user->getKey())],
            'phone' => ['nullable', 'string', 'max:30', new VietnamesePhone],
        ]);

        // Ngày sinh chỉ khai một lần (dùng để tặng quà sinh nhật); muốn sửa phải nhờ rạp.
        $birthDate = $request->validate([
            'birth_date' => ['nullable', 'date', 'before_or_equal:'.now()->subYears(self::MIN_ACCOUNT_AGE)->toDateString(), 'after:1900-01-01'],
        ], [
            'birth_date.before_or_equal' => 'Ngày sinh không hợp lệ: chủ tài khoản phải từ '.self::MIN_ACCOUNT_AGE.' tuổi trở lên.',
            'birth_date.after' => 'Ngày sinh không hợp lệ.',
        ])['birth_date'] ?? null;

        // Đổi email đăng nhập phải nhập lại mật khẩu (tránh người dùng chung máy chiếm tài khoản).
        $emailChanged = strtolower(trim($validated['email'])) !== strtolower((string) $user->email);
        if ($emailChanged) {
            $request->validate([
                'current_password_for_email' => ['required', 'current_password'],
            ], [
                'current_password_for_email.required' => 'Muốn đổi email, hãy nhập mật khẩu hiện tại.',
                'current_password_for_email.current_password' => 'Mật khẩu hiện tại không đúng.',
            ]);
            $validated['email'] = strtolower(trim($validated['email']));
        }

        $user->fill($validated);
        $birthNotice = null;
        if ($birthDate && ! $user->birth_date) {
            $user->forceFill(['birth_date' => $birthDate, 'birth_date_set_at' => now()]);
        } elseif ($birthDate && $user->birth_date && $user->birth_date->toDateString() !== \Illuminate\Support\Carbon::parse($birthDate)->toDateString()) {
            $birthNotice = ' Ngày sinh đã khai một lần nên không đổi được. Muốn sửa, hãy nhờ nhân viên rạp.';
        }
        if ($emailChanged && $user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail) {
            $user->forceFill(['email_verified_at' => null]);
        }
        $user->save();

        if ($emailChanged && $user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            [, $mailMessage] = EmailVerificationController::sendTo($user);
            $birthNotice .= ' Email mới cần được xác minh trước khi đặt vé. '.$mailMessage;
        }

        return back()->with('success', 'Cập nhật thông tin tài khoản thành công.'.$birthNotice);
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ]);

        // Lưu mật khẩu mới rồi đăng xuất mọi máy khác đang đăng nhập tài khoản này
        // (logoutOtherDevices cần mật khẩu đang dùng, nên phải gọi sau khi đã lưu mật khẩu mới).
        $request->user()->forceFill(['password' => Hash::make($validated['password'])])->save();
        Auth::logoutOtherDevices($validated['password']);

        return back()->with('success', 'Mật khẩu đã được cập nhật. Các máy khác đang đăng nhập tài khoản này đã bị đăng xuất.');
    }

    public function logout(Request $request)
    {
        if ($request->user()?->isAdminStaff()) {
            AdminActivityLog::create([
                'actor_id' => $request->user()->getKey(),
                'action' => 'admin.auth.logout',
                'http_method' => 'POST',
                'response_status' => 302,
            ]);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')
            ->with('success', 'Bạn đã đăng xuất.');
    }
}
