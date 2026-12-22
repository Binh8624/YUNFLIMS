<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'YUNFLIMS - Rạp chiếu phim')</title>
    @include('partials.site-icons')

    {{-- Phần giới thiệu khi khách gửi đường dẫn qua Zalo, Facebook, Messenger hoặc tìm trên Google. --}}
    @php
        $shareTitle = trim($__env->yieldContent('title', 'YUNFLIMS - Rạp chiếu phim'));
        $shareText = trim($__env->yieldContent('share_description')) ?: 'Xem lịch chiếu, chọn ghế và đặt vé xem phim tại rạp YUNFLIMS.';
        $shareImage = trim($__env->yieldContent('share_image')) ?: asset('images/chia-se.jpg');
    @endphp
    <meta name="description" content="{!! $shareText !!}">
    <meta property="og:site_name" content="YUNFLIMS">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:title" content="{!! $shareTitle !!}">
    <meta property="og:description" content="{!! $shareText !!}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{!! $shareImage !!}">
    <meta name="twitter:card" content="summary_large_image">

    {{-- Bootstrap và Bootstrap Icons được đóng gói qua Vite (không phụ thuộc CDN). Phải nạp trước CSS riêng. --}}
    @vite('resources/css/vendor.css')

    @include('partials.base-styles')

    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="{{ View::hasSection('hide_bottom_nav') ? '' : 'has-bottom-nav' }}">

<a class="skip-link" href="#noi-dung">Tới nội dung chính</a>

<nav class="navbar navbar-expand-lg navbar-dark sticky-top">
    <div class="container">
        <a class="navbar-brand brand" href="{{ route('home') }}">
            YUNFLIMS<span class="text-white">.</span>
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNavbar"
                aria-controls="mainNavbar"
                aria-expanded="false"
                aria-label="Mở menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav mx-auto">
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}" @if (request()->routeIs('home')) aria-current="page" @endif href="{{ route('home') }}">Trang chủ</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('movies.*') ? 'active' : '' }}" @if (request()->routeIs('movies.*')) aria-current="page" @endif href="{{ route('movies.index') }}">Phim</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('showtimes.*', 'bookings.seats') ? 'active' : '' }}" @if (request()->routeIs('showtimes.*', 'bookings.seats')) aria-current="page" @endif href="{{ route('showtimes.index') }}">Lịch chiếu</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('concessions.*') ? 'active' : '' }}" @if (request()->routeIs('concessions.*')) aria-current="page" @endif href="{{ route('concessions.index') }}">Bắp nước</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('services.vouchers', 'services.gift-cards') ? 'active' : '' }}" @if (request()->routeIs('services.vouchers', 'services.gift-cards')) aria-current="page" @endif href="{{ route('services.vouchers') }}">Ưu đãi</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('services.index') ? 'active' : '' }}" @if (request()->routeIs('services.index')) aria-current="page" @endif href="{{ route('services.index') }}">Rạp &amp; hỗ trợ</a>
                </li>
            </ul>

            <div class="navbar-tools d-flex gap-2 mt-3 mt-lg-0 align-items-lg-center">
                <form method="GET" action="{{ route('movies.index') }}" class="navbar-search" role="search">
                    <label class="visually-hidden" for="navbar-movie-search">Tìm phim</label>
                    <input id="navbar-movie-search" type="search" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Tìm phim..." list="navbar-movie-suggestions" data-movie-suggestions="{{ route('movies.suggestions') }}">
                    <datalist id="navbar-movie-suggestions"></datalist>
                    <button class="btn" type="submit" aria-label="Tìm phim"><i class="bi bi-search" aria-hidden="true"></i></button>
                </form>

                @auth
                    <div class="dropdown">
                        <button class="btn account-menu-toggle dropdown-toggle" type="button" id="accountMenu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tài khoản của {{ Auth::user()->name }}">
                            <span class="account-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(Auth::user()->shortName(), 0, 1)) }}</span>
                            <span class="account-menu-name">{{ Auth::user()->shortName() }}</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark" aria-labelledby="accountMenu">
                            <li class="account-menu-head">
                                <span class="account-menu-hello">Xin chào,</span>
                                <strong>{{ Auth::user()->name }}</strong>
                                <a href="{{ route('profile') }}">Đổi tên hiển thị</a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="{{ route('profile') }}"><i class="bi bi-person me-2"></i>Hồ sơ cá nhân</a></li>
                            <li><a class="dropdown-item" href="{{ route('membership.index') }}"><i class="bi bi-gem me-2"></i>Thành viên &amp; điểm</a></li>
                            <li><a class="dropdown-item" href="{{ route('favorites.index') }}"><i class="bi bi-heart me-2"></i>Phim yêu thích</a></li>
                            <li><a class="dropdown-item" href="{{ route('bookings.history') }}"><i class="bi bi-ticket-perforated me-2"></i>Vé của tôi</a></li>
                            @if (Auth::user()->isAdminStaff() && Auth::user()->managementHomeRoute() !== 'home')
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="{{ route(Auth::user()->managementHomeRoute()) }}"><i class="bi bi-speedometer2 me-2"></i>Vào trang quản lý</a></li>
                            @endif
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('logout') }}" method="POST" class="px-2">
                                    @csrf
                                    <button type="submit" class="btn btn-red w-100">Đăng xuất</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-light navbar-login">Đăng nhập</a>
                    <a href="{{ route('register') }}" class="btn btn-outline-light navbar-register">Đăng ký</a>
                @endauth

            </div>
        </div>
    </div>
</nav>

<main id="noi-dung" tabindex="-1">
        @if (session('success') || session('warning') || session('error'))
            <div class="container mt-3">
                @include('partials.flash')
            </div>
        @endif
        @yield('content')
</main>

<footer class="py-4">
    <div class="container">
        <div class="row g-4">
            <div class="col-12 col-lg-4">
                <a class="brand text-decoration-none" href="{{ route('home') }}">YUNFLIMS<span class="text-white">.</span></a>
                <p class="small">
                    Trải nghiệm điện ảnh theo cách của bạn.
                    Khám phá phim hay và tận hưởng những khoảnh khắc đáng nhớ.
                </p>
            </div>

            <div class="col-6 col-md">
                <h2 class="footer-title">Xem phim</h2>
                <ul class="footer-links">
                    <li><a href="{{ route('home') }}#movies">Phim đang chiếu</a></li>
                    <li><a href="{{ route('home') }}#coming-soon">Phim sắp chiếu</a></li>
                    <li><a href="{{ route('showtimes.index') }}">Lịch chiếu</a></li>
                    <li><a href="{{ route('concessions.index') }}">Bắp nước</a></li>
                </ul>
            </div>
            <div class="col-6 col-md">
                <h2 class="footer-title">Ưu đãi</h2>
                <ul class="footer-links">
                    <li><a href="{{ route('services.vouchers') }}">Khuyến mãi</a></li>
                    <li><a href="{{ route('membership.index') }}">Thành viên &amp; điểm</a></li>
                    <li><a href="{{ route('services.gift-cards') }}">Thẻ quà tặng</a></li>
                </ul>
            </div>
            <div class="col-6 col-md">
                <h2 class="footer-title">Hỗ trợ</h2>
                <ul class="footer-links">
                    <li><a href="{{ route('pages.support') }}">Câu hỏi thường gặp</a></li>
                    <li><a href="{{ route('pages.contact') }}">Liên hệ &amp; địa chỉ rạp</a></li>
                    <li><a href="{{ route('pages.refund') }}">Chính sách hoàn tiền</a></li>
                    <li><a href="{{ route('pages.age-rating') }}">Phân loại độ tuổi</a></li>
                </ul>
            </div>
            <div class="col-6 col-md">
                <h2 class="footer-title">YUNFLIMS</h2>
                <ul class="footer-links">
                    <li><a href="{{ route('pages.about') }}">Giới thiệu</a></li>
                    <li><a href="{{ route('pages.careers') }}">Tuyển dụng</a></li>
                    <li><a href="{{ route('pages.terms') }}">Điều khoản sử dụng</a></li>
                    <li><a href="{{ route('pages.privacy') }}">Chính sách bảo mật</a></li>
                </ul>
            </div>
        </div>

        <hr class="border-secondary">

        <p class="small text-center mb-0">
            &copy; {{ date('Y') }} Rạp chiếu phim YUNFLIMS. Bảo lưu mọi quyền.
        </p>
    </div>
</footer>

@unless (View::hasSection('hide_bottom_nav'))
    {{-- Điện thoại: menu dưới đáy màn hình như ứng dụng, ngón cái bấm tới được. --}}
    <nav class="bottom-nav d-lg-none" aria-label="Menu nhanh">
        @php
            $bottomNavItems = [
                ['route' => 'home', 'active' => ['home'], 'icon' => 'bi-house', 'activeIcon' => 'bi-house-fill', 'label' => 'Trang chủ'],
                ['route' => 'movies.index', 'active' => ['movies.*'], 'icon' => 'bi-film', 'activeIcon' => 'bi-film', 'label' => 'Phim'],
                ['route' => 'showtimes.index', 'active' => ['showtimes.*'], 'icon' => 'bi-calendar2-week', 'activeIcon' => 'bi-calendar2-week-fill', 'label' => 'Lịch chiếu'],
                ['route' => 'bookings.history', 'active' => ['bookings.history', 'bookings.show'], 'icon' => 'bi-ticket-perforated', 'activeIcon' => 'bi-ticket-perforated-fill', 'label' => 'Vé của tôi'],
                auth()->check()
                    ? ['route' => 'profile', 'active' => ['profile', 'membership.*', 'favorites.*', 'payments.*'], 'icon' => 'bi-person-circle', 'activeIcon' => 'bi-person-circle', 'label' => 'Tài khoản']
                    : ['route' => 'login', 'active' => ['login', 'register'], 'icon' => 'bi-box-arrow-in-right', 'activeIcon' => 'bi-box-arrow-in-right', 'label' => 'Đăng nhập'],
            ];
        @endphp
        @foreach ($bottomNavItems as $item)
            @php($isActive = request()->routeIs(...$item['active']))
            <a href="{{ route($item['route']) }}" class="bottom-nav-item{{ $isActive ? ' active' : '' }}" @if ($isActive) aria-current="page" @endif>
                <i class="bi {{ $isActive ? $item['activeIcon'] : $item['icon'] }}" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endunless

{{-- Khung nổi xem đoạn giới thiệu phim (dùng chung cho mọi nút "Xem giới thiệu"). --}}
<div class="modal fade trailer-modal" id="trailerModal" tabindex="-1" aria-labelledby="trailerModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6" id="trailerModalTitle">Đoạn giới thiệu phim</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="ratio ratio-16x9">
                <iframe data-trailer-frame title="Đoạn giới thiệu phim" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
            </div>
        </div>
    </div>
</div>

@stack('scripts')

</body>
</html>
