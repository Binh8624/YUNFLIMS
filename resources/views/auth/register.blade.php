
@extends('layouts.app')

@section('title', 'Đăng ký - YUNFLIMS')

@section('content')
<div class="container account-shell">
    <div class="account-card">
        <div class="text-center mb-4">
            <span class="hero-kicker">THÀNH VIÊN YUNFLIMS</span>
            <h1 class="mt-2 mb-2">Tạo tài khoản</h1>
            <p class="text-secondary mb-0">Lưu lại vé và quản lý trải nghiệm xem phim của bạn.</p>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('register.store') }}" method="POST">
            @csrf

            <div class="mb-3">
                <label for="register-name" class="form-label">Họ và tên</label>
                <input id="register-name" type="text" name="name"
                       class="form-control"
                       value="{{ old('name') }}" required
                       autocomplete="name">
            </div>

            <div class="mb-3">
                <label for="register-email" class="form-label">Email</label>
                <input id="register-email" type="email" name="email"
                       class="form-control"
                       value="{{ old('email') }}" required
                       autocomplete="email">
            </div>

            <div class="mb-3">
                <label for="register-phone" class="form-label">Số điện thoại (không bắt buộc)</label>
                <input id="register-phone" type="tel" name="phone"
                       class="form-control"
                       value="{{ old('phone') }}"
                       maxlength="30"
                       autocomplete="tel">
            </div>

            <div class="mb-3">
                <label for="register-password" class="form-label">Mật khẩu</label>
                <input id="register-password" type="password" name="password"
                       class="form-control" required
                       minlength="8" autocomplete="new-password">
                <small class="text-secondary">
                    Tối thiểu 8 ký tự.
                </small>
            </div>

            <div class="mb-4">
                <label for="register-password-confirmation" class="form-label">Xác nhận mật khẩu</label>
                <input id="register-password-confirmation" type="password" name="password_confirmation"
                       class="form-control" required
                       autocomplete="new-password">
            </div>

            <button class="btn btn-red w-100 py-2" type="submit">
                <i class="bi bi-person-plus me-2"></i>Tạo tài khoản
            </button>
        </form>

        @if (\App\Http\Controllers\GoogleAuthController::enabled())
            <div class="d-flex align-items-center my-3 text-secondary small">
                <hr class="flex-grow-1"><span class="px-2">hoặc</span><hr class="flex-grow-1">
            </div>
            <a href="{{ route('auth.google') }}" class="btn btn-light w-100 py-2 d-flex align-items-center justify-content-center gap-2">
                <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.6 5.4 2.6 13.2l7.9 6.2C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4 7.1-10 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.6c-.5-1.4-.8-3-.8-4.6s.3-3.2.8-4.6l-7.9-6.2C.9 16.5 0 20.1 0 24s.9 7.5 2.6 10.8l7.9-6.2z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.3 0-11.6-4.1-13.5-9.9l-7.9 6.2C6.6 42.6 14.6 48 24 48z"/></svg>
                Đăng ký bằng Google
            </a>
        @endif

        <p class="text-center mt-4 mb-0">
            Đã có tài khoản?
            <a href="{{ route('login') }}" class="text-danger">
                Đăng nhập
            </a>
        </p>
    </div>
</div>
@endsection
