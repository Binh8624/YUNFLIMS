@extends('layouts.app')

@section('title', 'Quản lý đơn đặt vé - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    @php
        $bookingStatuses = [
            'pending' => 'Chờ thanh toán',
            'confirmed' => 'Đã xác nhận',
            'cancelled' => 'Đã hủy',
        ];
        $paymentStatuses = [
            'pending' => 'Đang chờ',
            'paid' => 'Đã thanh toán',
            'failed' => 'Thất bại',
            'timeout' => 'Quá hạn',
            'cancelled' => 'Đã hủy',
        ];
    @endphp

    <div class="mb-4">
        <h1 class="h2 fw-bold mb-1">Đơn đặt vé</h1>
        <p class="text-secondary mb-0">Tra cứu theo mã đơn, tên, email hoặc số điện thoại.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="GET" class="row g-2 mb-3">
        <div class="col-12 col-md-5 col-xl-6">
            <label for="booking-search" class="visually-hidden">Tìm đơn đặt vé</label>
            <input
                id="booking-search"
                name="search"
                value="{{ $filters['search'] ?? '' }}"
                class="form-control"
                maxlength="100"
                placeholder="Mã đơn, tên, email hoặc số điện thoại"
            >
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="booking-status" class="visually-hidden">Trạng thái đơn</label>
            <select id="booking-status" name="status" class="form-select">
                <option value="">Mọi trạng thái đơn</option>
                @foreach ($bookingStatuses as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="booking-payment-status" class="visually-hidden">Trạng thái thanh toán</label>
            <select id="booking-payment-status" name="payment_status" class="form-select">
                <option value="">Mọi trạng thái thanh toán</option>
                @foreach ($paymentStatuses as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['payment_status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-1">
            <button type="submit" class="btn btn-outline-light w-100">Lọc</button>
        </div>
    </form>

    <div class="card bg-dark border-secondary">
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Khách hàng</th>
                        <th>Phim / suất</th>
                        <th>Ghế</th>
                        <th>Tổng tiền</th>
                        <th>Trạng thái</th>
                        <th><span class="visually-hidden">Thao tác</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bookings as $booking)
                        <tr>
                            <td class="text-warning text-nowrap">
                                {{ $booking->booking_code }}
                                <div class="small text-secondary">{{ $booking->created_at->format('d/m/Y H:i') }}</div>
                            </td>
                            <td>
                                {{ $booking->user->name }}
                                <div class="small text-secondary">{{ $booking->user->email }}</div>
                                @if ($booking->user->phone)
                                    <div class="small text-secondary">{{ $booking->user->phone }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $booking->showtime->movie->title }}
                                <div class="small text-secondary">
                                    {{ $booking->showtime->room->cinema->name }} ·
                                    {{ $booking->showtime->starts_at->format('d/m/Y H:i') }}
                                </div>
                            </td>
                            <td>{{ $booking->booking_seats_count }}</td>
                            <td class="text-nowrap">{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</td>
                            <td class="text-nowrap">
                                <span class="badge {{ $booking->status === 'confirmed' ? 'bg-success' : ($booking->status === 'cancelled' ? 'bg-secondary' : 'bg-warning text-dark') }}">
                                    {{ $bookingStatuses[$booking->status] ?? $booking->status }}
                                </span>
                                <span class="badge {{ $booking->payment_status === 'paid' ? 'bg-success' : ($booking->payment_status === 'failed' || $booking->payment_status === 'timeout' ? 'bg-danger' : 'bg-secondary') }}">
                                    {{ $paymentStatuses[$booking->payment_status] ?? $booking->payment_status }}
                                </span>
                            </td>
                            <td>
                                <a
                                    href="{{ route('admin.bookings.show', ['booking' => $booking] + request()->only(['search', 'status', 'payment_status', 'page'])) }}"
                                    class="btn btn-sm btn-outline-light"
                                >
                                    Chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-4">Không có đơn đặt vé phù hợp.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $bookings->links() }}</div>
</div>
@endsection
