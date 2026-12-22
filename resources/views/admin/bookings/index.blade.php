@extends('layouts.manage')

@section('title', 'Quản lý đơn đặt vé - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="mb-4"><h1 class="h2 fw-bold mb-1">Đơn đặt vé</h1><p class="text-secondary mb-0">Tra cứu đơn hàng, khách hàng, trạng thái thanh toán.</p></div>
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4"><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Mã đơn, tên, email hoặc số điện thoại"></div>
        <div class="col-md-2"><select name="status" class="form-select"><option value="">Mọi trạng thái đơn</option>@foreach (['pending' => 'Chờ thanh toán', 'confirmed' => 'Đã xác nhận', 'cancelled' => 'Đã hủy'] as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-2"><select name="payment_status" class="form-select"><option value="">Mọi trạng thái tiền</option>@foreach (['pending', 'paid', 'failed', 'timeout', 'cancelled', 'refunded'] as $status)<option value="{{ $status }}" @selected(request('payment_status') === $status)>{{ \App\Support\Labels::paymentStatus($status) }}</option>@endforeach</select></div>
        <div class="col-auto d-flex align-items-center"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="show_cancelled" value="1" id="show_cancelled" @checked($showAutoCancelled)><label class="form-check-label small" for="show_cancelled">Hiện đơn thất bại / quá hạn đã tự hủy</label></div></div>
        <div class="col-auto"><button class="btn btn-outline-light">Lọc đơn</button></div>
    </form>
    @if ($hiddenCount > 0)
        <p class="small text-secondary">Đang ẩn {{ number_format($hiddenCount, 0, ',', '.') }} đơn thanh toán thất bại hoặc quá hạn giữ ghế. Hệ thống tự hủy các đơn này và trả ghế; dữ liệu vẫn được lưu để đối soát.</p>
    @endif
    <div class="card bg-dark border-secondary"><div class="table-responsive">
        <table class="table table-cards table-dark table-hover align-middle mb-0"><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Phim / suất</th><th>Ghế</th><th>Tổng</th><th>Đơn / thanh toán</th><th></th></tr></thead>
            <tbody>@forelse ($bookings as $booking)
                <tr><td class="text-warning">{{ $booking->booking_code }}<div class="small text-secondary">{{ $booking->created_at->format('d/m/Y H:i') }}</div></td><td>{{ $booking->customer_name ?? $booking->user?->name ?? 'Khách tại quầy' }}<div class="small text-secondary">{{ $booking->customer_phone ?? $booking->user?->phone }}</div><div class="small text-secondary">{{ $booking->user?->email }}</div></td>
                    <td>{{ $booking->showtime->movie->title }}<div class="small text-secondary">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</div></td>
                    <td>{{ $booking->booking_seats_count }}</td><td>{{ number_format($booking->grandTotal(), 0, ',', '.') }} đ@if ($booking->concessionTotal() > 0 || (float) $booking->discount_amount > 0)<div class="small text-secondary">vé {{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</div>@endif</td>
                    <td><span class="badge bg-secondary">{{ \App\Support\Labels::bookingStatus($booking->status) }}</span> <span class="badge {{ $booking->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">{{ \App\Support\Labels::paymentStatus($booking->payment_status) }}</span></td>
                    <td><a href="{{ route('admin.bookings.show', ['booking' => $booking, ...request()->only(['search', 'status', 'payment_status', 'show_cancelled', 'page'])]) }}" class="btn btn-sm btn-outline-light">Chi tiết</a></td></tr>
            @empty<tr><td colspan="7" class="text-center text-secondary py-4">Không có đơn đặt vé.</td></tr>@endforelse</tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $bookings->links() }}</div>
</div>
@endsection
