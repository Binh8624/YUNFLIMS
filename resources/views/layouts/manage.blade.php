<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Trang quản lý - YUNFLIMS')</title>
    @include('partials.site-icons')

    {{-- Bootstrap và Bootstrap Icons được đóng gói qua Vite (không phụ thuộc CDN). Phải nạp trước CSS riêng. --}}
    @vite('resources/css/vendor.css')
    @include('partials.base-styles')
    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-pro-body">
@php
    /*
     * Một khu quản lý chung cho mọi tài khoản nội bộ (quản trị, quản lý rạp, bán vé, soát vé, nội dung).
     * Cùng một khung và một thanh menu; mỗi người chỉ thấy những mục mà quyền của mình cho phép.
     */
    $manageUser = auth()->user();
    $canManageCinema = $manageUser->can('manage-cinema');
    $manageNav = [
        'TỔNG QUAN' => [
            ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'icon' => 'bi-grid-1x2', 'label' => 'Bảng điều khiển', 'show' => $manageUser->can('manage-reports')],
            ['route' => 'staff.dashboard', 'match' => 'staff.dashboard', 'icon' => 'bi-sun', 'label' => 'Hôm nay tại rạp', 'show' => $manageUser->can('sell-tickets') || $manageUser->can('check-tickets')],
        ],
        'VẬN HÀNH' => [
            ['route' => 'admin.cinemas.index', 'match' => 'admin.cinemas.*', 'icon' => 'bi-building', 'label' => 'Rạp chiếu', 'show' => $canManageCinema],
            ['route' => 'admin.rooms.index', 'match' => 'admin.rooms.*', 'icon' => 'bi-door-open', 'label' => 'Phòng & sơ đồ ghế', 'show' => $canManageCinema],
            ['route' => 'admin.showtimes.index', 'match' => ['admin.showtimes.*', '!admin.showtimes.auto*'], 'icon' => 'bi-calendar2-week', 'label' => 'Lịch chiếu', 'show' => $canManageCinema],
            ['route' => 'admin.showtimes.auto', 'match' => 'admin.showtimes.auto*', 'icon' => 'bi-magic', 'label' => 'Tạo lịch tự động', 'show' => $canManageCinema],
            ['route' => 'admin.bookings.index', 'match' => 'admin.bookings.*', 'icon' => 'bi-ticket-perforated', 'label' => 'Đơn đặt vé', 'show' => $manageUser->can('manage-bookings')],
            ['route' => 'admin.reports.index', 'match' => 'admin.reports.*', 'icon' => 'bi-bar-chart-line', 'label' => 'Báo cáo doanh thu', 'show' => $manageUser->can('manage-reports')],
        ],
        'TẠI QUẦY' => [
            ['route' => 'staff.pos.index', 'match' => 'staff.pos.*', 'icon' => 'bi-cart3', 'label' => 'Bán vé tại quầy', 'show' => $manageUser->can('sell-tickets')],
            ['route' => 'staff.concessions.index', 'match' => 'staff.concessions.*', 'icon' => 'bi-cup-straw', 'label' => 'Bán đồ ăn', 'show' => $manageUser->can('manage-concessions')],
            ['route' => 'staff.scanner', 'match' => 'staff.scanner*', 'icon' => 'bi-qr-code-scan', 'label' => 'Soát vé', 'show' => $manageUser->can('check-tickets')],
            ['route' => 'staff.bookings.index', 'match' => 'staff.bookings.*', 'icon' => 'bi-receipt', 'label' => 'Nhận vé & tra cứu đơn', 'show' => $manageUser->can('sell-tickets')],
            ['route' => 'staff.transfers.index', 'match' => 'staff.transfers.*', 'icon' => 'bi-bank', 'label' => 'Chuyển khoản', 'show' => $manageUser->can('handle-cash')],
            ['route' => 'staff.refunds.index', 'match' => 'staff.refunds.*', 'icon' => 'bi-cash-coin', 'label' => 'Trả tiền cho khách', 'show' => $manageUser->can('handle-cash')],
            // Người quản lý rạp đã có mục "Lịch chiếu" ở trên, không cần thêm bản xem nhanh.
            ['route' => 'staff.schedule', 'match' => 'staff.schedule*', 'icon' => 'bi-calendar3', 'label' => 'Lịch chiếu hôm nay', 'show' => $manageUser->can('view-schedule') && ! $canManageCinema],
            ['route' => 'staff.reports', 'match' => 'staff.reports', 'icon' => 'bi-clipboard-data', 'label' => 'Báo cáo ca', 'show' => $manageUser->can('staff-reports')],
            ['route' => 'staff.shifts.index', 'match' => 'staff.shifts.*', 'icon' => 'bi-arrow-left-right', 'label' => 'Giao ca', 'show' => $manageUser->can('handle-cash')],
        ],
        'NỘI DUNG & CẤU HÌNH' => [
            ['route' => 'admin.movies.index', 'match' => 'admin.movies.*', 'icon' => 'bi-film', 'label' => 'Phim', 'show' => $manageUser->can('manage-content')],
            ['route' => 'admin.news-posts.index', 'match' => 'admin.news-posts.*', 'icon' => 'bi-megaphone', 'label' => 'Tin tức & sự kiện', 'show' => $manageUser->can('manage-content')],
            ['route' => 'admin.concession-products.index', 'match' => 'admin.concession-products.*', 'icon' => 'bi-basket', 'label' => 'Bắp nước', 'show' => $manageUser->can('manage-content')],
            ['route' => 'admin.promotions.index', 'match' => 'admin.promotions.*', 'icon' => 'bi-percent', 'label' => 'Mã giảm giá', 'show' => $manageUser->can('manage-pricing')],
            ['route' => 'admin.formats.index', 'match' => 'admin.formats.*', 'icon' => 'bi-badge-3d', 'label' => 'Định dạng', 'show' => $manageUser->can('manage-content')],
            ['route' => 'admin.pricing.index', 'match' => 'admin.pricing.*', 'icon' => 'bi-tags', 'label' => 'Quy tắc giá', 'show' => $manageUser->can('manage-pricing')],
            ['route' => 'admin.reviews.index', 'match' => 'admin.reviews.*', 'icon' => 'bi-star', 'label' => 'Đánh giá', 'show' => $manageUser->can('manage-content')],
        ],
        'TÀI KHOẢN' => [
            ['route' => 'admin.users.index', 'match' => 'admin.users.*', 'icon' => 'bi-people', 'label' => 'Người dùng & quyền', 'show' => $manageUser->can('manage-users')],
            ['route' => 'admin.activity-logs.index', 'match' => 'admin.activity-logs.*', 'icon' => 'bi-journal-text', 'label' => 'Nhật ký hoạt động', 'show' => $manageUser->can('manage-users')],
        ],
    ];
    $isActive = function (array|string $match): bool {
        $match = (array) $match;
        $exclude = array_map(fn ($m) => ltrim($m, '!'), array_filter($match, fn ($m) => str_starts_with($m, '!')));
        $include = array_filter($match, fn ($m) => ! str_starts_with($m, '!'));

        return request()->routeIs(...$include) && ($exclude === [] || ! request()->routeIs(...$exclude));
    };
    $isManager = $manageUser->can('manage-reports') || $manageUser->can('manage-content') || $manageUser->can('manage-users');
    $manageCinemas = $manageUser->managesAllCinemas()
        ? null
        : $manageUser->assignedCinemas()->orderBy('name')->pluck('name');
@endphp

<header class="admin-pro-topbar">
    <button class="admin-pro-menu-toggle" type="button" data-admin-sidebar-toggle aria-controls="adminProSidebar" aria-expanded="false" aria-label="Mở hoặc thu gọn menu">
        <i class="bi bi-list" aria-hidden="true"></i>
    </button>
    <a class="admin-pro-brand" href="{{ route($manageUser->managementHomeRoute()) }}">
        <span>YUNFLIMS</span><small>{{ $isManager ? 'QUẢN LÝ' : 'NHÂN VIÊN' }}</small>
    </a>
    @can('manage-content')
        <form class="admin-pro-search" method="GET" action="{{ route('admin.movies.index') }}" role="search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input name="search" value="{{ request()->routeIs('admin.movies.*') ? request('search') : '' }}" placeholder="Tìm phim trong hệ thống..." aria-label="Tìm phim trong hệ thống">
            <button type="submit" class="visually-hidden">Tìm</button>
        </form>
    @else
        <div class="admin-pro-cinema" title="Rạp bạn đang làm việc">
            <i class="bi bi-building" aria-hidden="true"></i>
            <span>{{ $manageCinemas === null ? 'Tất cả rạp' : ($manageCinemas->isEmpty() ? 'Chưa được phân công rạp' : $manageCinemas->join(', ')) }}</span>
        </div>
    @endcan
    <div class="admin-pro-account">
        <a class="admin-pro-logout" href="{{ route('home') }}" title="Mở trang dành cho khách" aria-label="Mở trang dành cho khách">
            <i class="bi bi-globe" aria-hidden="true"></i>
        </a>
        <span class="admin-pro-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($manageUser->name, 0, 1)) }}</span>
        <span class="admin-pro-account-name">
            {{ $manageUser->name }}
            <small>{{ $manageUser->role_label }}</small>
        </span>
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button class="admin-pro-logout" type="submit" title="Đăng xuất" aria-label="Đăng xuất">
                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
            </button>
        </form>
    </div>
</header>

<main>
    <div class="admin-pro-shell">
        <button class="admin-pro-backdrop" type="button" data-admin-sidebar-toggle aria-label="Đóng menu"></button>
        <aside class="admin-pro-sidebar" id="adminProSidebar" aria-label="Menu trang quản lý">
            <nav class="admin-pro-nav">
                @foreach ($manageNav as $section => $items)
                    @php
                        $visible = array_filter($items, fn ($item) => $item['show']);
                    @endphp
                    @continue($visible === [])
                    <span class="admin-pro-nav-label">{{ $section }}</span>
                    @foreach ($visible as $item)
                        @php($active = $isActive($item['match']))
                        <a class="admin-pro-link {{ $active ? 'active' : '' }}" @if ($active) aria-current="page" @endif href="{{ route($item['route']) }}" title="{{ $item['label'] }}">
                            <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                @endforeach
            </nav>
            <div class="admin-pro-sidebar-foot"><span class="admin-pro-status-dot"></span> {{ $manageUser->role_label }}</div>
        </aside>
        <div class="admin-pro-main">
            @include('partials.flash', ['wrapperClass' => 'admin-pro-notice no-print'])
            @yield('content')
            <div class="admin-pro-footer no-print">YUNFLIMS <span>·</span> {{ date('Y') }}</div>
        </div>
    </div>
</main>

@stack('scripts')
</body>
</html>
