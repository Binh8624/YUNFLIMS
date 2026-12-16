<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'YUNFLIMS - Rạp chiếu phim')</title>

    {{-- Bootstrap và Bootstrap Icons được đóng gói qua Vite (không phụ thuộc CDN). Phải nạp trước CSS riêng. --}}
    @vite('resources/css/vendor.css')

    @include('partials.base-styles')

    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="{{ request()->is('admin*') ? 'admin-pro-body' : '' }}">

@if (request()->is('admin*') && auth()->check() && auth()->user()->isAdminStaff())
    <header class="admin-pro-topbar">
        <button class="admin-pro-menu-toggle" type="button" data-admin-sidebar-toggle aria-controls="adminProSidebar" aria-expanded="false" aria-label="Mở điều hướng quản trị">
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>
        <a class="admin-pro-brand" href="{{ route('admin.dashboard') }}">
            <span>YUNFLIMS</span><small>QUẢN TRỊ</small>
        </a>
        <form class="admin-pro-search" method="GET" action="{{ route('admin.movies.index') }}" role="search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input name="search" value="{{ request()->routeIs('admin.movies.*') ? request('search') : '' }}" placeholder="Tìm phim trong hệ thống..." aria-label="Tìm phim trong hệ thống">
            <button type="submit" class="visually-hidden">Tìm</button>
        </form>
        <div class="admin-pro-account">
            <span class="admin-pro-avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="admin-pro-account-name">{{ auth()->user()->name }}</span>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button class="admin-pro-logout" type="submit" title="Đăng xuất" aria-label="Đăng xuất">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                </button>
            </form>
        </div>
    </header>
@else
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
                            <li><a class="dropdown-item" href="{{ route('bookings.history') }}"><i class="bi bi-ticket-perforated me-2"></i>Lịch sử đặt vé</a></li>
                            @if (Auth::user()->isAdminStaff())
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="{{ route('staff.dashboard') }}"><i class="bi bi-person-workspace me-2"></i>Khu vực nhân viên</a></li>
                                @can('manage-reports')
                                    <li><a class="dropdown-item" href="{{ route('admin.dashboard') }}"><i class="bi bi-speedometer2 me-2"></i>Tổng quan rạp được phân công</a></li>
                                @endcan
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
@endif

<main>
    @if (request()->is('admin*') && auth()->check() && auth()->user()->isAdminStaff())
        <div class="admin-pro-shell">
            <button class="admin-pro-backdrop" type="button" data-admin-sidebar-toggle aria-label="Đóng điều hướng quản trị"></button>
            <aside class="admin-pro-sidebar" id="adminProSidebar" aria-label="Điều hướng quản trị">
                <nav class="admin-pro-nav">
                    <span class="admin-pro-nav-label">TỔNG QUAN</span>
                    @can('manage-reports')
                        <a class="admin-pro-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><i class="bi bi-grid-1x2" aria-hidden="true"></i><span>Bảng điều khiển</span></a>
                    @endcan
                    @if (auth()->user()->hasPermission('sell_tickets') || auth()->user()->hasPermission('check_tickets'))
                        <a class="admin-pro-link {{ request()->routeIs('staff.*') ? 'active' : '' }}" href="{{ route('staff.dashboard') }}"><i class="bi bi-person-workspace" aria-hidden="true"></i><span>Khu vực nhân viên</span></a>
                    @endif

                    <span class="admin-pro-nav-label">VẬN HÀNH</span>
                    @can('manage-cinema')
                        <a class="admin-pro-link {{ request()->routeIs('admin.cinemas.*') ? 'active' : '' }}" href="{{ route('admin.cinemas.index') }}"><i class="bi bi-building" aria-hidden="true"></i><span>Rạp chiếu</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.rooms.*') ? 'active' : '' }}" href="{{ route('admin.rooms.index') }}"><i class="bi bi-door-open" aria-hidden="true"></i><span>Phòng &amp; sơ đồ ghế</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.showtimes.*') ? 'active' : '' }}" href="{{ route('admin.showtimes.index') }}"><i class="bi bi-calendar2-week" aria-hidden="true"></i><span>Lịch chiếu</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.showtimes.auto') ? 'active' : '' }}" href="{{ route('admin.showtimes.auto') }}"><i class="bi bi-magic" aria-hidden="true"></i><span>Tạo lịch tự động</span></a>
                    @endcan
                    @can('manage-bookings')
                        <a class="admin-pro-link {{ request()->routeIs('admin.bookings.*') ? 'active' : '' }}" href="{{ route('admin.bookings.index') }}"><i class="bi bi-ticket-perforated" aria-hidden="true"></i><span>Đơn đặt vé</span></a>
                    @endcan
                    @can('manage-reports')
                        <a class="admin-pro-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Báo cáo doanh thu</span></a>
                    @endcan

                    @can('manage-content')
                        <span class="admin-pro-nav-label">NỘI DUNG &amp; CẤU HÌNH</span>
                        <a class="admin-pro-link {{ request()->routeIs('admin.movies.*') ? 'active' : '' }}" href="{{ route('admin.movies.index') }}"><i class="bi bi-film" aria-hidden="true"></i><span>Phim</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.concession-products.*') ? 'active' : '' }}" href="{{ route('admin.concession-products.index') }}"><i class="bi bi-cup-straw" aria-hidden="true"></i><span>Bắp nước</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.promotions.*') ? 'active' : '' }}" href="{{ route('admin.promotions.index') }}"><i class="bi bi-ticket-perforated" aria-hidden="true"></i><span>Mã giảm giá</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.formats.*') ? 'active' : '' }}" href="{{ route('admin.formats.index') }}"><i class="bi bi-badge-3d" aria-hidden="true"></i><span>Định dạng</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.pricing.*') ? 'active' : '' }}" href="{{ route('admin.pricing.index') }}"><i class="bi bi-tags" aria-hidden="true"></i><span>Quy tắc giá</span></a>
                        <a class="admin-pro-link {{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}" href="{{ route('admin.reviews.index') }}"><i class="bi bi-star" aria-hidden="true"></i><span>Đánh giá</span></a>
                    @endcan

                    @can('manage-users')
                        <span class="admin-pro-nav-label">TÀI KHOẢN</span>
                        <a class="admin-pro-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}"><i class="bi bi-people" aria-hidden="true"></i><span>Người dùng &amp; quyền</span></a>
                        <span class="admin-pro-nav-label">HỆ THỐNG</span>
                        <a class="admin-pro-link {{ request()->routeIs('admin.activity-logs.*') ? 'active' : '' }}" href="{{ route('admin.activity-logs.index') }}"><i class="bi bi-journal-text" aria-hidden="true"></i><span>Nhật ký hoạt động</span></a>
                    @endcan
                </nav>
                <div class="admin-pro-sidebar-foot"><span class="admin-pro-status-dot"></span> Hệ thống quản trị</div>
            </aside>
            <div class="admin-pro-main">
                @include('partials.flash', ['wrapperClass' => 'admin-pro-notice'])
                @yield('content')
                <div class="admin-pro-footer">YUNFLIMS QUẢN TRỊ <span>·</span> {{ date('Y') }}</div>
            </div>
        </div>
    @else
        @if (session('success') || session('warning') || session('error'))
            <div class="container mt-3">
                @include('partials.flash')
            </div>
        @endif
        @yield('content')
    @endif
</main>

@unless (request()->is('admin*') && auth()->check() && auth()->user()->isAdminStaff())
<footer class="py-4">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <a class="brand text-decoration-none" href="{{ route('home') }}">YUNFLIMS<span class="text-white">.</span></a>
                <p class="small">
                    Trải nghiệm điện ảnh theo cách của bạn.
                    Khám phá phim hay và tận hưởng những khoảnh khắc đáng nhớ.
                </p>
            </div>

            <div class="col-md-3">
                <h6 class="text-white">Khám phá</h6>
                <p><a href="{{ route('home') }}#movies"><i class="bi bi-film me-2"></i>Phim đang chiếu</a></p>
                <p><a href="{{ route('showtimes.index') }}"><i class="bi bi-calendar2-week me-2"></i>Lịch chiếu</a></p>
                <p><a href="{{ route('services.vouchers') }}"><i class="bi bi-stars me-2"></i>Khuyến mãi</a></p>
                <p><a href="{{ route('services.gift-cards') }}"><i class="bi bi-gift me-2"></i>Thẻ quà tặng</a></p>
            </div>

            <div class="col-md-4">
                <h6 class="text-white">Liên hệ</h6>
                <p class="small"><a href="{{ route('services.index') }}#cinema-formats"><i class="bi bi-building me-2"></i>Địa chỉ và số điện thoại các cụm rạp</a></p>
                <p class="small"><a href="{{ route('services.index') }}#support"><i class="bi bi-question-circle me-2"></i>Hỗ trợ &amp; câu hỏi thường gặp</a></p>
            </div>
        </div>

        <hr class="border-secondary">

        <p class="small text-center mb-0">
            &copy; {{ date('Y') }} Rạp chiếu phim YUNFLIMS. Bảo lưu mọi quyền.
        </p>
    </div>
</footer>
@endunless

@stack('scripts')

</body>
</html>

<!-- Test Git Commit -->