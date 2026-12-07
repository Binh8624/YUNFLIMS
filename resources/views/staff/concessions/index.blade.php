@extends('layouts.app')

@section('title', 'Đơn đồ ăn tại quầy - YUNFLIMS')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">VẬN HÀNH QUẦY BẮP NƯỚC</span>
            <h1 class="h2 mt-2 mb-0">Đơn đồ ăn</h1>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('staff.scanner') }}" class="btn btn-outline-success"><i class="bi bi-qr-code-scan me-1"></i>Soát QR</a>
            <a href="{{ route('staff.dashboard') }}" class="btn btn-outline-light">Khu vực nhân viên</a>
        </div>
    </div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <section class="cinema-panel p-3 p-lg-4 mb-4">
        <h2 class="h5">Tạo đơn bán đồ ăn tại quầy</h2>
        <p class="small text-secondary">Thanh toán tiền mặt; không cần chọn phim hoặc suất chiếu. Giá lấy trực tiếp từ danh mục.</p>
        <form method="POST" action="{{ route('staff.concessions.store') }}" id="staff-food-sale">
            @csrf
            <input type="hidden" name="pos_request_key" value="{{ $idempotencyKey }}">
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-5">
                    <label class="form-label" for="food-sale-cinema">Rạp nhận hàng</label>
                    <select class="form-select" name="cinema_id" id="food-sale-cinema" required>
                        <option value="">Chọn rạp</option>
                        @foreach ($cinemas as $cinema)
                            <option value="{{ $cinema->id }}" @selected(old('cinema_id') == $cinema->id)>{{ $cinema->name }} · {{ $cinema->city }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="food-sale-name">Tên khách (tùy chọn)</label>
                    <input class="form-control" id="food-sale-name" name="customer_name" maxlength="255" value="{{ old('customer_name') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="food-sale-phone">Điện thoại (nếu không nhập tên)</label>
                    <input class="form-control" id="food-sale-phone" name="customer_phone" maxlength="30" value="{{ old('customer_phone') }}" inputmode="tel">
                </div>
            </div>
            @if ($products->isEmpty())
                <div class="alert alert-secondary mb-0">Chưa có sản phẩm đang kinh doanh.</div>
            @else
                <div class="row g-2">
                    @foreach ($products as $product)
                        <div class="col-sm-6 col-lg-4 col-xl-3">
                            <label class="d-flex justify-content-between align-items-center gap-2 border border-secondary rounded p-2 h-100">
                                <span><strong class="d-block">{{ $product->name }}</strong><small class="text-secondary">{{ number_format((float) $product->price, 0, ',', '.') }} đ</small></span>
                                <input type="number" class="form-control form-control-sm staff-food-quantity" style="width:76px" name="items[{{ $product->id }}]" min="0" max="20" value="{{ old('items.'.$product->id, 0) }}" data-price="{{ $product->price }}" aria-label="Số lượng {{ $product->name }}">
                            </label>
                        </div>
                    @endforeach
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3">
                    <strong>Tổng dự kiến: <span id="staff-food-total">0</span> đ</strong>
                    <button class="btn btn-danger" type="submit">Thu tiền mặt và tạo mã nhận hàng</button>
                </div>
            @endif
        </form>
    </section>

    <form method="GET" class="cinema-panel p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-lg-4">
                <label for="food-search" class="form-label">Mã đơn, tên hoặc liên hệ khách hàng</label>
                <input id="food-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control">
            </div>
            <div class="col-md-4 col-lg-2">
                <label for="food-status" class="form-label">Thanh toán</label>
                <select id="food-status" name="status" class="form-select">
                    <option value="">Tất cả</option>
                    <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Chờ thanh toán</option>
                    <option value="paid" @selected(($filters['status'] ?? '') === 'paid')>Đã thanh toán</option>
                    <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Đã hủy</option>
                </select>
            </div>
            <div class="col-md-4 col-lg-2">
                <label for="food-fulfillment" class="form-label">Nhận hàng</label>
                <select id="food-fulfillment" name="fulfillment_status" class="form-select">
                    <option value="">Tất cả</option>
                    <option value="pending" @selected(($filters['fulfillment_status'] ?? '') === 'pending')>Chờ chuẩn bị</option>
                    <option value="preparing" @selected(($filters['fulfillment_status'] ?? '') === 'preparing')>Đang chuẩn bị</option>
                    <option value="ready" @selected(($filters['fulfillment_status'] ?? '') === 'ready')>Sẵn sàng nhận</option>
                    <option value="completed" @selected(($filters['fulfillment_status'] ?? '') === 'completed')>Đã nhận</option>
                    <option value="cancelled" @selected(($filters['fulfillment_status'] ?? '') === 'cancelled')>Đã hủy</option>
                </select>
            </div>
            <div class="col-md-4 col-lg-1">
                <label for="food-from" class="form-label">Từ</label>
                <input id="food-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control">
            </div>
            <div class="col-md-4 col-lg-1">
                <label for="food-to" class="form-label">Đến</label>
                <input id="food-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control">
            </div>
            <div class="col-md-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-outline-light flex-fill" type="submit">Lọc đơn</button>
                <a href="{{ route('staff.concessions.index') }}" class="btn btn-outline-secondary">Xóa</a>
            </div>
        </div>
    </form>

    <div class="table-responsive cinema-panel p-3">
        <table class="table table-dark table-hover align-middle mb-0">
            <thead><tr><th>Mã đơn</th><th>Rạp</th><th>Khách / loại đơn</th><th>Tạo lúc</th><th>Thanh toán</th><th>Nhận hàng</th><th class="text-end">Tổng đồ ăn</th><th></th></tr></thead>
            <tbody>
                @forelse ($orders as $order)
                    @php
                        $cinemaName = $order->cinema?->name ?? $order->booking?->showtime?->room?->cinema?->name ?? '—';
                        $paymentLabels = ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy'];
                        $fulfillmentLabels = ['pending' => 'Chờ chuẩn bị', 'preparing' => 'Đang chuẩn bị', 'ready' => 'Sẵn sàng nhận', 'completed' => 'Đã nhận', 'cancelled' => 'Đã hủy'];
                    @endphp
                    <tr>
                        <td class="text-warning">{{ $order->order_code }}</td>
                        <td>{{ $cinemaName }}</td>
                        <td>
                            {{ $order->customer_name ?? ($order->booking_id ? 'Đơn kèm vé '.$order->booking->booking_code : ($order->user?->name ?? 'Bán tại quầy')) }}
                            @if ($order->customer_phone)<div class="small text-secondary">{{ $order->customer_phone }}</div>@endif
                            <div class="small text-secondary">Nhân viên: {{ $order->creator?->name ?? 'Khách trực tuyến' }}</div>
                        </td>
                        <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $paymentLabels[$order->status] ?? $order->status }}</td>
                        <td>{{ $fulfillmentLabels[$order->fulfillment_status] ?? $order->fulfillment_status }}</td>
                        <td class="text-end">{{ number_format((float) $order->total_amount, 0, ',', '.') }} đ</td>
                        <td class="text-end"><a href="{{ route('staff.concessions.show', $order) }}" class="btn btn-sm btn-outline-light">Chi tiết</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-5">Chưa có đơn đồ ăn trong phạm vi rạp được phân công.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $orders->links() }}</div>
</div>
<script>
    (() => {
        const quantities = Array.from(document.querySelectorAll('.staff-food-quantity'));
        const total = document.getElementById('staff-food-total');
        const updateTotal = () => {
            const amount = quantities.reduce((sum, input) => {
                const quantity = Math.max(0, Math.min(20, Number.parseInt(input.value, 10) || 0));
                return sum + quantity * Number(input.dataset.price || 0);
            }, 0);
            total.textContent = new Intl.NumberFormat('vi-VN').format(amount);
        };
        quantities.forEach((input) => input.addEventListener('input', updateTotal));
        updateTotal();
    })();
</script>
@endsection
