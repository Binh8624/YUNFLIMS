@extends('layouts.app')

@section('title', 'Xác minh email - YUNFLIMS')

@section('content')
<div class="container account-shell">
    <div class="account-card">
        <div class="text-center mb-4">
            <span class="hero-kicker">Rạp chiếu phim YUNFLIMS</span>
            <h1 class="mt-2 mb-2">Xác minh email</h1>
            <p class="text-secondary mb-0">
                Chúng tôi đã gửi một thư tới <strong>{{ $user->email }}</strong>.
                Hãy mở thư và bấm nút <strong>"Xác minh email"</strong> để bắt đầu đặt vé.
            </p>
        </div>

        <ul class="text-secondary small">
            <li>Không thấy thư? Xem cả mục Thư rác hoặc Quảng cáo.</li>
            <li>Liên kết trong thư có hiệu lực trong 60 phút.</li>
            <li>Gõ nhầm email? Vào <a href="{{ route('profile') }}" class="text-danger">Tài khoản</a> để sửa rồi gửi lại thư.</li>
        </ul>

        <form action="{{ route('verification.send') }}" method="POST" class="mt-3">
            @csrf
            <button class="btn btn-red w-100 py-2" type="submit">
                <i class="bi bi-envelope me-2"></i>Gửi lại thư xác minh
            </button>
        </form>

        <p class="text-center mt-4 mb-0">
            <a href="{{ route('home') }}" class="text-danger">Về trang chủ</a>
        </p>
    </div>
</div>
@endsection
