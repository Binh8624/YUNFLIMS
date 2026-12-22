@extends('layouts.manage')

@section('title', 'Hôm nay tại rạp - YUNFLIMS')

@php
    $staffUser = auth()->user();
    $showCinemaName = $cinemas->count() !== 1;
    $actions = array_values(array_filter([
        $staffUser->can('sell-tickets') ? ['route' => 'staff.pos.index', 'icon' => 'bi-ticket-perforated', 'tone' => 'red', 'title' => 'Bán vé tại quầy', 'text' => 'Chọn suất, ghế và đồ ăn; giá tự tính.'] : null,
        $staffUser->can('check-tickets') ? ['route' => 'staff.scanner', 'icon' => 'bi-qr-code-scan', 'tone' => 'green', 'title' => 'Soát vé', 'text' => 'Quét mã QR vé xem phim hoặc đồ ăn.'] : null,
        $staffUser->can('manage-concessions') ? ['route' => 'staff.concessions.index', 'icon' => 'bi-cup-straw', 'tone' => 'amber', 'title' => 'Đơn đồ ăn', 'text' => 'Thu tiền, chuẩn bị và giao đồ ăn.'] : null,
        $staffUser->can('sell-tickets') ? ['route' => 'staff.bookings.index', 'icon' => 'bi-search', 'tone' => 'blue', 'title' => 'Tra cứu và in lại vé', 'text' => 'Tìm đơn của khách theo mã hoặc số điện thoại.'] : null,
        $staffUser->can('view-schedule') ? ['route' => 'staff.schedule', 'icon' => 'bi-calendar3', 'tone' => 'slate', 'title' => 'Lịch chiếu và sơ đồ ghế', 'text' => 'Xem ghế còn trống của từng suất.'] : null,
        $staffUser->can('staff-reports') ? ['route' => 'staff.reports', 'icon' => 'bi-bar-chart-line', 'tone' => 'blue', 'title' => 'Báo cáo ca', 'text' => 'Tiền vé và tiền đồ ăn trong ca.'] : null,
        $staffUser->can('handle-cash') ? ['route' => 'staff.shifts.index', 'icon' => 'bi-arrow-left-right', 'tone' => 'amber', 'title' => 'Mở ca / giao ca', 'text' => 'Ghi tiền đầu ca, chốt tiền cuối ca.'] : null,
        ['route' => 'profile', 'icon' => 'bi-person-gear', 'tone' => 'slate', 'title' => 'Tài khoản cá nhân', 'text' => 'Cập nhật thông tin, đổi mật khẩu.'],
    ]));
@endphp

@section('content')
<div class="container py-4 py-lg-5 staff-today">
    <header class="staff-today-head">
        <div>
            <span class="hero-kicker">HÔM NAY TẠI RẠP</span>
            <h1 class="h2 fw-bold mt-2 mb-1">Xin chào, {{ $staffUser->name }}</h1>
            <p class="text-secondary mb-0">
                {{ $staffUser->role_label }}
                @if ($cinemas->isNotEmpty())
                    · {{ $cinemas->pluck('name')->implode(', ') }}
                @endif
            </p>
        </div>
        <div class="staff-today-date">
            <span>{{ \Illuminate\Support\Str::ucfirst(now()->locale('vi')->translatedFormat('l')) }}</span>
            <strong>{{ now()->format('d/m/Y') }}</strong>
        </div>
    </header>

    @if ($cinemas->isEmpty() && \App\Models\User::normalizeRole($staffUser->role) !== \App\Models\User::ROLE_SUPER_ADMIN)
        <div class="alert alert-warning">Tài khoản chưa được phân công rạp. Vui lòng liên hệ quản trị viên.</div>
    @endif

    @can('handle-cash')
        @if ($openShift)
            <div class="staff-shift-banner is-open">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <span>Bạn đang trong ca từ <strong>{{ $openShift->opened_at->format('H:i') }}</strong>@if ($openShift->cinema) tại {{ $openShift->cinema->name }}@endif.</span>
                <a href="{{ route('staff.shifts.index') }}" class="btn btn-sm btn-outline-light ms-auto">Xem ca</a>
            </div>
        @else
            <div class="staff-shift-banner">
                <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                <span>Bạn chưa mở ca. Hãy mở ca và ghi số tiền đầu ca trước khi thu tiền mặt.</span>
                <a href="{{ route('staff.shifts.index') }}" class="btn btn-sm btn-warning ms-auto">Mở ca</a>
            </div>
        @endif
    @endcan

    <div class="row g-3 mb-4">
        @foreach (array_filter([
            ['Suất chiếu hôm nay', $todayShowtimes, 'bi-calendar2-week', 'Tại các rạp bạn phụ trách'],
            ['Đơn vé đã thu', $todaySales, 'bi-receipt', $staffUser->hasPermission('manage_reports') ? 'Toàn rạp trong ngày' : 'Do bạn bán trong ngày'],
            $staffUser->can('manage-concessions') ? ['Đơn đồ ăn đang xử lý', $openFoodOrders, 'bi-cup-straw', 'Chờ làm, đang làm hoặc chờ giao'] : null,
        ]) as [$label, $value, $icon, $note])
            <div class="col-6 col-md-4">
                <article class="admin-stat-card{{ (int) $value === 0 ? ' is-zero' : '' }}">
                    <div class="admin-stat-top">
                        <span>{{ $label }}</span>
                        <span class="admin-stat-icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                    </div>
                    <strong class="admin-stat-value">{{ number_format($value, 0, ',', '.') }}</strong>
                    <div class="admin-stat-note">{{ $note }}</div>
                </article>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-lg-7 order-lg-2">
            <section class="admin-panel">
                <div class="admin-panel-heading">
                    <h2><i class="bi bi-clock me-1" aria-hidden="true"></i> Suất sắp chiếu</h2>
                    @can('view-schedule')
                        <a href="{{ route('staff.schedule') }}" class="small">Cả ngày</a>
                    @endcan
                </div>
                <div class="admin-panel-body">
                    @forelse ($upcomingShowtimes as $showtime)
                        @php
                            $capacity = (int) ($showtime->room?->active_seats_count ?? 0);
                            $taken = (int) $showtime->occupied_seats_count;
                            $percent = $capacity > 0 ? min(100, round($taken / $capacity * 100)) : 0;
                            $started = $showtime->starts_at->isPast();
                            $minutes = (int) now()->diffInMinutes($showtime->starts_at);
                        @endphp
                        <div class="staff-upcoming-row">
                            <div class="staff-upcoming-time{{ $started ? ' is-started' : '' }}">
                                <strong>{{ $showtime->starts_at->format('H:i') }}</strong>
                                @unless ($showtime->starts_at->isToday())<small>từ ngày {{ $showtime->starts_at->format('d/m') }}</small>@endunless
                                <span>{{ $started ? 'Đang chiếu' : ($minutes < 60 ? 'còn '.$minutes.' phút' : 'còn '.intdiv($minutes, 60).' giờ') }}</span>
                            </div>
                            <div class="staff-upcoming-info">
                                <strong>{{ $showtime->movie?->title }}</strong>
                                <span>{{ $showtime->room?->name }}@if ($showCinemaName && $showtime->room?->cinema) · {{ $showtime->room->cinema->name }}@endif</span>
                                <div class="staff-upcoming-bar" role="img" aria-label="Đã có người {{ $taken }} trên {{ $capacity }} ghế">
                                    <span style="--fill: {{ $percent }}%" class="{{ $percent >= 80 ? 'is-full' : '' }}"></span>
                                </div>
                            </div>
                            <div class="staff-upcoming-seats">
                                <strong>{{ $capacity - $taken }}</strong>
                                <span>ghế trống</span>
                            </div>
                        </div>
                    @empty
                        <p class="text-secondary mb-0">Hôm nay không còn suất chiếu nào sắp bắt đầu.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <div class="col-lg-5 order-lg-1">
            <h2 class="h6 text-secondary text-uppercase mb-3">Việc cần làm</h2>
            <nav class="staff-action-grid" aria-label="Việc cần làm">
                @foreach ($actions as $action)
                    <a href="{{ route($action['route']) }}" class="staff-action tone-{{ $action['tone'] }}">
                        <span class="staff-action-icon"><i class="bi {{ $action['icon'] }}" aria-hidden="true"></i></span>
                        <span class="staff-action-text">
                            <strong>{{ $action['title'] }}</strong>
                            <small>{{ $action['text'] }}</small>
                        </span>
                        <i class="bi bi-chevron-right staff-action-arrow" aria-hidden="true"></i>
                    </a>
                @endforeach
            </nav>
        </div>
    </div>
</div>
@endsection
