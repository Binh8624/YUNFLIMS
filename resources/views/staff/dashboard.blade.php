@extends('layouts.staff')

@section('title', 'Khu vực nhân viên - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="mb-4">
        <span class="hero-kicker">KHU VỰC NHÂN VIÊN</span>
        <h1 class="display-6 fw-bold mt-2">Xin chào, {{ auth()->user()->name }}</h1>
        <p class="text-secondary mb-0">{{ auth()->user()->role_label }}</p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-4">
            <div class="cinema-panel p-3 h-100"><span class="small text-secondary">Suất chiếu hôm nay</span><strong class="d-block fs-3">{{ number_format($todayShowtimes, 0, ',', '.') }}</strong></div>
        </div>
        <div class="col-sm-4">
            <div class="cinema-panel p-3 h-100"><span class="small text-secondary">Đơn vé đã thu</span><strong class="d-block fs-3">{{ number_format($todaySales, 0, ',', '.') }}</strong></div>
        </div>
        @can('manage-concessions')
            <div class="col-sm-4">
                <div class="cinema-panel p-3 h-100"><span class="small text-secondary">Đơn đồ ăn đang xử lý</span><strong class="d-block fs-3">{{ number_format($openFoodOrders, 0, ',', '.') }}</strong></div>
            </div>
        @endcan
    </div>

    @if ($cinemas->isEmpty() && \App\Models\User::normalizeRole(auth()->user()->role) !== \App\Models\User::ROLE_SUPER_ADMIN)
        <div class="alert alert-warning">Tài khoản chưa được phân công rạp. Vui lòng liên hệ quản trị viên.</div>
    @endif

    <div class="row g-3">
        @can('sell-tickets')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.pos.index') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-ticket-perforated fs-2 text-danger" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Bán vé tại quầy</h2>
                    <p class="text-secondary mb-0">Chọn suất chiếu, ghế và đồ ăn; giá được tính tự động.</p>
                </a>
            </div>
        @endcan

        @can('manage-concessions')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.concessions.index') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-cup-straw fs-2 text-warning" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Đơn đồ ăn</h2>
                    <p class="text-secondary mb-0">Thu tiền, chuẩn bị và theo dõi đơn nhận tại quầy.</p>
                </a>
            </div>
        @endcan

        @can('check-tickets')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.scanner') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-qr-code-scan fs-2 text-success" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Soát QR</h2>
                    <p class="text-secondary mb-0">Xác thực vé xem phim hoặc QR nhận đồ ăn.</p>
                </a>
            </div>
        @endcan

        @can('sell-tickets')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.bookings.index') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-receipt fs-2 text-info" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Tra cứu và in lại vé</h2>
                    <p class="text-secondary mb-0">Tìm đơn trong phạm vi rạp được phân công.</p>
                </a>
            </div>
        @endcan

        @can('view-schedule')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.schedule') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-calendar3 fs-2 text-light" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Lịch chiếu và sơ đồ ghế</h2>
                    <p class="text-secondary mb-0">Lọc theo ngày, phim, phòng; xem tình trạng ghế từng suất.</p>
                </a>
            </div>
        @endcan

        @can('staff-reports')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.reports') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-bar-chart-line fs-2 text-primary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Báo cáo ca</h2>
                    <p class="text-secondary mb-0">Doanh thu vé và đồ ăn được tổng hợp riêng.</p>
                </a>
            </div>
        @endcan

        @can('handle-cash')
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('staff.shifts.index') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                    <i class="bi bi-arrow-left-right fs-2 text-warning" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Mở ca / giao ca</h2>
                    <p class="text-secondary mb-0">Ghi tiền đầu ca, chốt tiền mặt cuối ca và in phiếu bàn giao.</p>
                </a>
            </div>
        @endcan

        <div class="col-md-6 col-xl-4">
            <a href="{{ route('profile') }}" class="cinema-panel d-block p-4 text-decoration-none h-100">
                <i class="bi bi-person-gear fs-2 text-secondary" aria-hidden="true"></i>
                <h2 class="h5 mt-3">Tài khoản cá nhân</h2>
                <p class="text-secondary mb-0">Cập nhật thông tin hoặc đổi mật khẩu.</p>
            </a>
        </div>
    </div>
</div>
@endsection
