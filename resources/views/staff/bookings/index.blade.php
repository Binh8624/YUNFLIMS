@extends('layouts.manage')

@section('title', 'Tra cứu đơn - YUNFLIMS')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">QUẢN LÝ ĐƠN</span>
            <h1 class="h2 mt-2 mb-0">Nhận vé, tra cứu và in lại vé</h1>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ route('staff.tickets.lookup') }}" class="cinema-panel p-3 mb-3">
        @csrf
        <label class="form-label fw-bold" for="issue-code"><i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>Khách nhận vé tại quầy: quét mã QR của khách hoặc nhập mã đơn</label>
        <div class="d-flex gap-2">
            <input id="issue-code" name="code" class="form-control form-control-lg" value="{{ old('code') }}" autocomplete="off" placeholder="VD: YF-ABC123XYZ789" autofocus>
            <button class="btn btn-red btn-lg" type="submit">Mở</button>
        </div>
    </form>

    <form method="GET" class="cinema-panel p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-lg-4">
                <label class="form-label" for="booking-search">Mã đơn, tên, email hoặc số điện thoại</label>
                <input id="booking-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control">
            </div>
            <div class="col-md-3 col-lg-2">
                <label class="form-label" for="booking-status">Trạng thái</label>
                <select id="booking-status" name="status" class="form-select">
                    <option value="">Tất cả</option>
                    <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Chờ thanh toán</option>
                    <option value="confirmed" @selected(($filters['status'] ?? '') === 'confirmed')>Đã xác nhận</option>
                    <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Đã hủy</option>
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <label class="form-label" for="booking-payment-status">Thanh toán</label>
                <select id="booking-payment-status" name="payment_status" class="form-select">
                    <option value="">Tất cả</option>
                    <option value="pending" @selected(($filters['payment_status'] ?? '') === 'pending')>Chờ thanh toán</option>
                    <option value="paid" @selected(($filters['payment_status'] ?? '') === 'paid')>Đã thanh toán</option>
                    <option value="cancelled" @selected(($filters['payment_status'] ?? '') === 'cancelled')>Đã hủy</option>
                    <option value="timeout" @selected(($filters['payment_status'] ?? '') === 'timeout')>Hết hạn</option>
                    <option value="refunded" @selected(($filters['payment_status'] ?? '') === 'refunded')>Đã hoàn tiền</option>
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <label class="form-label" for="booking-from">Từ ngày</label>
                <input id="booking-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control">
            </div>
            <div class="col-md-3 col-lg-2">
                <label class="form-label" for="booking-to">Đến ngày</label>
                <input id="booking-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control">
            </div>
            <div class="col-12 text-end">
                <button class="btn btn-danger" type="submit">Lọc đơn</button>
                <a href="{{ route('staff.bookings.index') }}" class="btn btn-outline-secondary">Xóa lọc</a>
            </div>
        </div>
    </form>

    <div class="table-responsive cinema-panel p-3">
        <table class="table table-cards table-dark table-hover align-middle mb-0">
            <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Phim / suất</th><th>Rạp</th><th>Ngày đặt</th><th>Tiền vé</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td class="text-warning">{{ $booking->booking_code }}</td>
                        <td>{{ $booking->customer_name ?? $booking->user?->name ?? 'Khách tại quầy' }}<div class="small text-secondary">{{ $booking->customer_phone ?? $booking->user?->email }}</div></td>
                        <td>{{ $booking->showtime->movie->title }}<div class="small text-secondary">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</div></td>
                        <td>{{ $booking->showtime->room->cinema->name }}</td>
                        <td>{{ $booking->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</td>
                        <td>
                            <span class="badge {{ $booking->status === 'confirmed' ? 'bg-success' : ($booking->status === 'cancelled' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                {{ ['pending' => 'Chờ thanh toán', 'confirmed' => 'Đã xác nhận', 'cancelled' => 'Đã hủy'][$booking->status] }}
                            </span>
                            <span class="badge bg-secondary">{{ ['used' => 'Đã soát toàn bộ', 'partial' => 'Đã soát một phần', 'cancelled' => 'Đã hủy vé'][$booking->ticket_status] ?? 'Chưa soát' }}</span>
                        </td>
                        <td><a href="{{ route('staff.bookings.show', [$booking, ...request()->query()]) }}" class="btn btn-sm btn-outline-light">Chi tiết / in</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-5">Không tìm thấy đơn trong phạm vi rạp được phân công.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $bookings->links() }}</div>
</div>
@endsection
