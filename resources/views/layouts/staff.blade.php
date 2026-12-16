<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Khu vực nhân viên - YUNFLIMS')</title>
    @vite('resources/css/vendor.css')
    @include('partials.base-styles')
    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="staff-body">
@php
    $staffUser = auth()->user();
    $staffCinemas = $staffUser->assignedCinemas()->orderBy('name')->pluck('name');
    $staffNav = [
        ['route' => 'staff.dashboard', 'match' => 'staff.dashboard', 'icon' => 'bi-house', 'label' => 'Tổng quan', 'can' => null],
        ['route' => 'staff.pos.index', 'match' => 'staff.pos.*', 'icon' => 'bi-ticket-perforated', 'label' => 'Bán vé', 'can' => 'sell-tickets'],
        ['route' => 'staff.concessions.index', 'match' => 'staff.concessions.*', 'icon' => 'bi-cup-straw', 'label' => 'Đồ ăn', 'can' => 'manage-concessions'],
        ['route' => 'staff.scanner', 'match' => 'staff.scanner*', 'icon' => 'bi-qr-code-scan', 'label' => 'Soát vé', 'can' => 'check-tickets'],
        ['route' => 'staff.bookings.index', 'match' => 'staff.bookings.*', 'icon' => 'bi-receipt', 'label' => 'Đơn vé', 'can' => 'sell-tickets'],
        ['route' => 'staff.transfers.index', 'match' => 'staff.transfers.*', 'icon' => 'bi-bank', 'label' => 'Chuyển khoản', 'can' => 'handle-cash'],
        ['route' => 'staff.schedule', 'match' => 'staff.schedule*', 'icon' => 'bi-calendar3', 'label' => 'Lịch chiếu', 'can' => 'view-schedule'],
        ['route' => 'staff.reports', 'match' => 'staff.reports', 'icon' => 'bi-bar-chart-line', 'label' => 'Báo cáo ca', 'can' => 'staff-reports'],
        ['route' => 'staff.shifts.index', 'match' => 'staff.shifts.*', 'icon' => 'bi-arrow-left-right', 'label' => 'Giao ca', 'can' => 'handle-cash'],
    ];
@endphp
<nav class="navbar navbar-expand-xl navbar-dark staff-navbar sticky-top">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand brand d-flex align-items-center gap-2" href="{{ route('staff.dashboard') }}">
            YUNFLIMS<span class="staff-badge">NHÂN VIÊN</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#staffNavbar"
                aria-controls="staffNavbar" aria-expanded="false" aria-label="Mở menu nhân viên">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="staffNavbar">
            <ul class="navbar-nav me-auto">
                @foreach ($staffNav as $item)
                    @if (! $item['can'] || $staffUser->can($item['can']))
                        @php($active = request()->routeIs($item['match']))
                        <li class="nav-item">
                            <a class="nav-link {{ $active ? 'active' : '' }}" @if ($active) aria-current="page" @endif href="{{ route($item['route']) }}">
                                <i class="bi {{ $item['icon'] }} me-1" aria-hidden="true"></i>{{ $item['label'] }}
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
            <div class="d-flex flex-wrap flex-xl-nowrap align-items-center gap-2 mt-2 mt-xl-0 small">
                <span class="text-secondary staff-cinema-info" title="Rạp được phân công">
                    <i class="bi bi-building me-1" aria-hidden="true"></i>{{ $staffCinemas->isEmpty() ? 'Chưa phân công rạp' : $staffCinemas->join(', ') }}
                </span>
                <span class="text-light staff-user-info" title="{{ $staffUser->role_label }}"><i class="bi bi-person-badge me-1" aria-hidden="true"></i>{{ $staffUser->name }}</span>
                @can('manage-reports')
                    <a class="btn btn-sm btn-outline-light" href="{{ route('admin.dashboard') }}"><i class="bi bi-speedometer2"></i> Quản trị</a>
                @endcan
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('home') }}" title="Về trang khách"><i class="bi bi-globe"></i></a>
                <form action="{{ route('logout') }}" method="POST" class="d-inline">
                    @csrf
                    <button class="btn btn-sm btn-red" type="submit"><i class="bi bi-box-arrow-right"></i><span class="d-xl-none d-xxl-inline"> Đăng xuất</span></button>
                </form>
            </div>
        </div>
    </div>
</nav>

<main class="staff-main">
    @if (session('success') || session('warning') || session('error'))
        <div class="container mt-3 no-print">
            @include('partials.flash')
        </div>
    @endif
    @yield('content')
</main>

@stack('scripts')
</body>
</html>
