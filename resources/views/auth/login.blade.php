
@extends('layouts.app')

@section('title', 'Đăng nhập - YUNFLIMS')

@section('content')
<div class="container account-shell">
    <div class="account-card">
        <div class="text-center mb-4">
            <span class="hero-kicker">RẠP CHIẾU PHIM YUNFLIMS</span>
            <h1 class="mt-2 mb-2">Chào mừng trở lại</h1>
            <p class="text-secondary mb-0">Đăng nhập để tiếp tục hành trình điện ảnh của bạn.</p>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif


        <form action="{{ route('login.store') }}" method="POST">
            @csrf

            <div class="mb-3">
                <label for="login-email" class="form-label">Email</label>
                <input id="login-email" type="email" name="email"
                       class="form-control"
                       value="{{ old('email') }}" required
                       autocomplete="username">
            </div>

            <div class="mb-3">
                <label for="login-password" class="form-label">Mật khẩu</label>
                <input id="login-password" type="password" name="password"
                       class="form-control" required
                       autocomplete="current-password">
            </div>

            <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox"
                       name="remember" value="1" id="remember">
                <label class="form-check-label" for="remember">
                    Ghi nhớ đăng nhập
                </label>
            </div>
                <a href="{{ route('password.request') }}" class="text-danger small">Quên mật khẩu?</a>
            </div>

            <button class="btn btn-red w-100 py-2" type="submit">
                <i class="bi bi-box-arrow-in-right me-2"></i>Đăng nhập
            </button>
        </form>

        @if (\App\Http\Controllers\GoogleAuthController::enabled())
            <div class="d-flex align-items-center my-3 text-secondary small">
                <hr class="flex-grow-1"><span class="px-2">hoặc</span><hr class="flex-grow-1">
            </div>
            <a href="{{ route('auth.google') }}" class="btn btn-light w-100 py-2 d-flex align-items-center justify-content-center gap-2">
                <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.6 5.4 2.6 13.2l7.9 6.2C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4 7.1-10 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.6c-.5-1.4-.8-3-.8-4.6s.3-3.2.8-4.6l-7.9-6.2C.9 16.5 0 20.1 0 24s.9 7.5 2.6 10.8l7.9-6.2z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.3 0-11.6-4.1-13.5-9.9l-7.9 6.2C6.6 42.6 14.6 48 24 48z"/></svg>
                Đăng nhập bằng Google
            </a>
        @endif

        <p class="text-center mt-4 mb-0">
            Chưa có tài khoản?
            <a href="{{ route('register') }}" class="text-danger">
                Đăng ký ngay
            </a>
        </p>
    </div>
</div>
@endsection
