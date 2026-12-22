@extends('layouts.app')

@section('title', 'Liên hệ - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="mx-auto ys-page-xwide">
        <div class="text-center mb-5">
            <span class="hero-kicker">LIÊN HỆ</span>
            <h1 class="fw-bold mt-2">Liên hệ với rạp</h1>
            <p class="text-secondary mx-auto mb-0 ys-page-medium">Đến quầy vé hoặc gọi cho rạp gần bạn. Khi hỏi về vé đã đặt, bạn mang theo mã đặt vé nhé.</p>
        </div>
        <div class="row g-3 mb-5">
            @forelse ($cinemas as $cinema)
                <div class="{{ $cinemas->count() === 1 ? 'col-12' : 'col-md-6' }}">
                    <article class="cinema-panel h-100 p-4">
                        <h2 class="h5">{{ $cinema->name }}</h2>
                        <p class="text-secondary mb-2"><i class="bi bi-geo-alt me-2" aria-hidden="true"></i>{{ collect([$cinema->address, $cinema->city])->filter()->unique()->join(', ') }}</p>
                        @if ($cinema->phone)
                            <p class="mb-2"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $cinema->phone) }}"><i class="bi bi-telephone me-2" aria-hidden="true"></i>{{ $cinema->phone }}</a></p>
                        @endif
                        <a class="btn btn-sm btn-outline-light mt-2" href="{{ route('showtimes.index', ['cinema_id' => $cinema->id]) }}">Lịch chiếu tại rạp này</a>
                    </article>
                </div>
            @empty
                <div class="col-12"><div class="cinema-panel p-4 text-secondary">Địa chỉ các rạp đang được cập nhật.</div></div>
            @endforelse
        </div>
        <h2 class="h4 mb-3">Việc bạn có thể tự làm ngay</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="feature-box h-100">
                    <i class="bi bi-ticket-perforated feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Xem lại vé, hủy vé</h2>
                    <p class="text-secondary mb-0">Mở <a href="{{ route('bookings.history') }}">Vé của tôi</a>, chọn vé cần xem.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-box h-100">
                    <i class="bi bi-key feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Quên mật khẩu</h2>
                    <p class="text-secondary mb-0">Vào trang <a href="{{ route('password.request') }}">Lấy lại mật khẩu</a> và nhập email đã đăng ký.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-box h-100">
                    <i class="bi bi-question-circle feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Câu hỏi thường gặp</h2>
                    <p class="text-secondary mb-0">Cách đặt vé, thanh toán, hoàn tiền có ở <a href="{{ route('pages.support') }}">trang hỗ trợ</a>.</p>
                </div>
            </div>
        </div>
        <p class="small text-secondary mt-4 mb-0"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Nhân viên rạp không bao giờ hỏi mật khẩu của bạn.</p>
    </div>
</div>
@endsection
