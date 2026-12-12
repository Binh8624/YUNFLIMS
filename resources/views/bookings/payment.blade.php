@extends('layouts.app')

@section('title', 'Thanh toán vé - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="card bg-dark text-white border-secondary mx-auto cinema-panel" style="max-width: 760px;">
        <div class="card-body p-4">
            <h1 class="h3 mb-4">Thanh toán vé</h1>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif
            @if ($booking->status === 'pending' && $booking->hold_expires_at)
                <div class="alert alert-warning">
                    Ghế được giữ đến {{ $booking->hold_expires_at->format('d/m/Y H:i:s') }}.
                    Còn lại <strong id="hold-countdown" data-expires-at="{{ $booking->hold_expires_at->timestamp }}">15:00</strong> để hoàn tất thanh toán.
                </div>
            @endif

            <div class="row g-3 mb-4">
                <div class="col-md-6"><span class="text-secondary">Mã đặt vé</span><div class="text-warning fw-bold">{{ $booking->booking_code }}</div></div>
                <div class="col-md-6"><span class="text-secondary">Phim</span><div>{{ $booking->showtime->movie->title }}</div></div>
                <div class="col-md-6"><span class="text-secondary">Rạp / phòng</span><div>{{ $booking->showtime->room->cinema->name }} · {{ $booking->showtime->room->name }}</div></div>
                <div class="col-md-6"><span class="text-secondary">Suất chiếu</span><div>{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</div></div>
                <div class="col-12">
                    <span class="text-secondary">Ghế</span>
                    <div class="d-flex flex-wrap gap-2 mt-1">
                        @foreach ($booking->bookingSeats as $bookingSeat)
                            <span class="badge bg-secondary">{{ $bookingSeat->seat->seat_code }} · {{ number_format((float) $bookingSeat->price, 0, ',', '.') }} đ</span>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 border-top border-secondary pt-3">
                <div><span class="text-secondary">Tổng thanh toán</span><div class="h3 text-warning mb-0">{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</div></div>
                @if ($booking->status === 'pending' && $mockPaymentEnabled)
                    <div class="w-100 text-center">
                        <p class="mb-2">Quét mã QR để mở trang xác nhận thanh toán mô phỏng</p>
                        <div class="d-inline-block bg-white p-2 rounded mb-3">{!! $mockPaymentQr !!}</div>
                        <form method="POST" action="{{ $mockPaymentConfirmUrl }}">
                            @csrf
                            <button class="btn btn-warning btn-lg" type="submit">Hoàn tất thanh toán mô phỏng</button>
                        </form>
                        <p class="small text-secondary mt-2 mb-0">Chỉ dùng để kiểm thử trên môi trường local/testing; không phát sinh giao dịch MoMo thật.</p>
                    </div>
                @elseif ($booking->status === 'pending' && $momoConfigured)
                    <form method="POST" action="{{ route('bookings.payment.momo', $booking) }}">
                        @csrf
                        <button class="btn btn-danger btn-lg" type="submit">
                            <i class="bi bi-wallet2 me-2" aria-hidden="true"></i>Thanh toán bằng MoMo
                        </button>
                    </form>
                @elseif ($booking->payment_status === 'paid')
                    <a class="btn btn-success" href="{{ route('bookings.show', $booking) }}">Xem vé đã xác nhận</a>
                @elseif ($booking->status === 'pending')
                    <div class="alert alert-danger mb-0">MoMo chưa được cấu hình cho môi trường này.</div>
                @else
                    <span class="badge bg-secondary">Đơn đã hết hạn hoặc đã hủy</span>
                @endif
            </div>
            <p class="small text-secondary mt-3 mb-0">
                @if ($momoConfigured)
                    Vé chỉ được xác nhận sau khi hệ thống nhận và xác minh thông báo thanh toán chính thức từ MoMo.
                @else
                    Đơn chưa thanh toán sẽ tự động hủy sau 15 phút và ghế được mở lại cho khách khác.
                @endif
            </p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const holdCountdown = document.getElementById('hold-countdown');
    if (holdCountdown) {
        const expiresAt = Number(holdCountdown.dataset.expiresAt) * 1000;
        const updateCountdown = () => {
            const remaining = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
            const minutes = Math.floor(remaining / 60);
            const seconds = remaining % 60;
            holdCountdown.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
            if (remaining === 0) {
                window.location.reload();
                return;
            }
            window.setTimeout(updateCountdown, 1000);
        };
        updateCountdown();
    }
</script>
@endpush
