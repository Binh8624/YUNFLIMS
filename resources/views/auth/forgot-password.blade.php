@extends('layouts.app')

@section('title', 'Quên mật khẩu - YUNFLIMS')

@section('content')
<div class="container account-shell">
    <div class="account-card">
        <div class="text-center mb-4">
            <span class="hero-kicker">Rạp chiếu phim YUNFLIMS</span>
            <h1 class="mt-2 mb-2">Quên mật khẩu</h1>
            <p class="text-secondary mb-0">Nhập email đã đăng ký, chúng tôi sẽ gửi vào hộp thư một đường dẫn để đặt lại mật khẩu.</p>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form action="{{ route('password.email') }}" method="POST">
            @csrf
            <div class="mb-4">
                <label for="forgot-email" class="form-label">Email</label>
                <input id="forgot-email" type="email" name="email" class="form-control"
                       value="{{ old('email') }}" required autocomplete="username">
            </div>
            <button class="btn btn-red w-100 py-2" type="submit">
                <i class="bi bi-envelope me-2"></i>Gửi email đặt lại mật khẩu
            </button>
        </form>

        <p class="text-center mt-4 mb-0">
            <a href="{{ route('login') }}" class="text-danger">Quay lại đăng nhập</a>
        </p>
    </div>
</div>
@endsection
