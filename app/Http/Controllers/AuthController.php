<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]+$/'],
            'password' => 'required|string|min:8|confirmed',
        ], [
            'phone.regex' => 'Số điện thoại chỉ gồm chữ số và các ký tự + ( ) . -',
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

        return redirect()->route('home')
            ->with('success', 'Đăng ký tài khoản thành công!');
    }

    public function showLogin()
    {
        return view('auth.login');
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

                $role = User::normalizeRole(Auth::user()->role);
                $landingRoute = in_array($role, User::BRANCH_ROLES, true)
                    ? 'staff.dashboard'
                    : ($role === User::ROLE_CONTENT_STAFF ? 'admin.movies.index' : 'admin.dashboard');

                return redirect()->intended(route($landingRoute));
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]+$/'],
        ], [
            'phone.regex' => 'Số điện thoại chỉ gồm chữ số và các ký tự + ( ) . -',
        ]);

        // Ngày sinh chỉ khai một lần (dùng để tặng quà sinh nhật); muốn sửa phải nhờ rạp.
        $birthDate = $request->validate([
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
        ], [
            'birth_date.before' => 'Ngày sinh phải trước hôm nay.',
            'birth_date.after' => 'Ngày sinh không hợp lệ.',
        ])['birth_date'] ?? null;

        $user->fill($validated);
        if ($birthDate && ! $user->birth_date) {
            $user->forceFill(['birth_date' => $birthDate, 'birth_date_set_at' => now()]);
        }
        $user->save();

        return back()->with('success', 'Cập nhật thông tin tài khoản thành công.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Mật khẩu đã được cập nhật thành công.');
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
