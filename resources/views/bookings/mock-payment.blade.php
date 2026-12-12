@extends('layouts.app')

@section('title', 'Thanh toán mô phỏng - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="card bg-dark text-white border-secondary mx-auto cinema-panel" style="max-width: 640px;">
        <div class="card-body p-4">
            @if ($booking->status === 'confirmed' && $booking->payment_status === 'paid')
                <h1 class="h3 text-success">Thanh toán đã xác nhận</h1>
                <p>Đơn {{ $booking->booking_code }} đã được thanh toán.</p>
                <a class="btn btn-success" href="{{ route('tickets.verify', ['bookingCode' => $booking->booking_code]) }}">Xem vé</a>
            @elseif ($booking->status === 'pending' && $confirmUrl)
                <h1 class="h3 mb-3">Xác nhận thanh toán mô phỏng</h1>
                <p class="text-secondary">Đây là giao dịch kiểm thử, không trừ tiền thật.</p>
                <dl class="row">
                    <dt class="col-5 text-secondary">Mã đơn</dt><dd class="col-7">{{ $booking->booking_code }}</dd>
                    <dt class="col-5 text-secondary">Phim</dt><dd class="col-7">{{ $booking->showtime->movie->title }}</dd>
                    <dt class="col-5 text-secondary">Rạp / phòng</dt><dd class="col-7">{{ $booking->showtime->room->cinema->name }} · {{ $booking->showtime->room->name }}</dd>
                    <dt class="col-5 text-secondary">Ghế</dt><dd class="col-7">{{ $booking->bookingSeats->map(fn ($item) => $item->seat->seat_code)->join(', ') }}</dd>
                    <dt class="col-5 text-secondary">Số tiền</dt><dd class="col-7 text-warning fw-bold">{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</dd>
                    <dt class="col-5 text-secondary">Hạn thanh toán</dt><dd class="col-7">{{ $booking->hold_expires_at->format('d/m/Y H:i:s') }}</dd>
                </dl>
                <form method="POST" action="{{ $confirmUrl }}">
                    @csrf
                    <button class="btn btn-warning btn-lg w-100" type="submit">Xác nhận đã thanh toán (mô phỏng)</button>
                </form>
            @else
                <h1 class="h3 text-danger">Đơn đã hết hạn hoặc đã hủy</h1>
                <p>Ghế đã được giải phóng và có thể được khách khác chọn.</p>
                <a class="btn btn-outline-light" href="{{ route('showtimes.index') }}">Chọn suất chiếu khác</a>
            @endif
        </div>
    </div>
</div>
@endsection
