@extends('layouts.app')

@section('title', 'Thông tin vé - YUNFLIMS')

@section('content')
<div class="container py-5">
    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="card bg-dark text-white border-secondary mx-auto cinema-panel"
         style="max-width:820px;">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
                <div>
                    <h2 class="mb-1">
                        @if ($booking->status === 'confirmed')
                            <span class="text-success">Vé đã xác nhận</span>
                        @elseif ($booking->status === 'pending')
                            <span class="text-warning">Vé chờ thanh toán</span>
                        @else
                            <span class="text-danger">Vé đã hủy</span>
                        @endif
                    </h2>
                    <p class="mb-0 text-secondary">Mã đặt vé: <strong class="text-warning">{{ $booking->booking_code }}</strong></p>
                </div>

                @if ($booking->status === 'pending')
                    <a href="{{ route('bookings.payment', $booking) }}" class="btn btn-red">Thanh toán ngay</a>
                @endif
            </div>

            @if ($booking->status === 'pending')
                @include('bookings.partials.hold-countdown', [
                    'active' => true,
                    'remainingSeconds' => $holdRemainingSeconds,
                ])
            @endif

            @if ($pendingOnlinePayment ?? null)
                <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
                    <div>
                        Giao dịch <strong>{{ $pendingOnlinePayment->order_ref }}</strong> ({{ \App\Support\Labels::paymentMethod($pendingOnlinePayment->gateway) }}) đang chờ bên thanh toán xác nhận.
                        Nếu bạn đã thanh toán xong, bấm kiểm tra để cập nhật ngay.
                    </div>
                    <form method="POST" action="{{ route('bookings.payment.check', $booking) }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-dark">Kiểm tra lại thanh toán</button>
                    </form>
                </div>
            @endif

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="mb-3">
                        <p class="mb-1 text-secondary">Phim</p>
                        <h4 class="mb-0">{{ $booking->showtime->movie->title }}</h4>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <p class="mb-1 text-secondary">Rạp</p>
                            <p class="mb-0">{{ $booking->showtime->room->cinema->name ?? 'YUNFLIMS' }}</p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1 text-secondary">Phòng</p>
                            <p class="mb-0">{{ $booking->showtime->room->name }}</p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1 text-secondary">Suất chiếu</p>
                            <p class="mb-0">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1 text-secondary">Phương thức thanh toán</p>
                            <p class="mb-0">
                                @if ($booking->payment_method)
                                    {{ \App\Support\Labels::paymentMethod($booking->payment_method) }}
                                @else
                                    Chưa thanh toán
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="mt-4">
                        <p class="text-secondary mb-2">Ghế đã chọn</p>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($booking->bookingSeats as $bookingSeat)
                                <span class="badge bg-success px-3 py-2">
                                    {{ $bookingSeat->seat->seat_code ?? ($bookingSeat->seat->row_number . $bookingSeat->seat->seat_number) }}@if (($bookingSeat->ticket_type ?? 'adult') !== 'adult') · {{ \App\Services\TicketTypePricing::label($bookingSeat->ticket_type) }}@endif
                                </span>
                            @endforeach
                        </div>
                        @if ($booking->bookingSeats->contains(fn ($bookingSeat) => ($bookingSeat->ticket_type ?? 'adult') !== 'adult'))
                            <p class="small text-warning mt-2 mb-0"><i class="bi bi-person-vcard me-1"></i>Đơn có vé ưu đãi: mang theo thẻ học sinh, sinh viên, căn cước hoặc giấy tờ chứng minh tuổi để xuất trình khi vào phòng chiếu.</p>
                        @endif
                    </div>
                </div>

                <div class="col-lg-4 text-center border-start border-secondary">
                    @if ($booking->status === 'confirmed' && $booking->bookingSeats->isNotEmpty())
                        <p class="text-secondary mb-2">Mã QR riêng cho từng ghế</p>
                        @foreach ($booking->bookingSeats as $bookingSeat)
                            @if ($bookingSeat->ticket_code)
                                <div class="d-inline-block bg-white p-2 rounded mb-3">
                                    {!! $bookingSeat->qrSvg() !!}
                                    <div class="small text-dark fw-bold">{{ $bookingSeat->seat->seat_code ?? ($bookingSeat->seat->row_number.$bookingSeat->seat->seat_number) }}</div>
                                </div>
                            @endif
                        @endforeach
                    @endif

                    <div class="mt-4">
                        <p class="text-secondary mb-1">Trạng thái thanh toán</p>
                        <strong class="{{ $booking->payment_status === 'paid' ? 'text-success' : 'text-warning' }}">
                            {{ $booking->payment_status === 'paid' ? 'Đã thanh toán' : 'Chưa thanh toán' }}
                        </strong>
                    </div>

                    <div class="mt-4">
                        @if ($booking->concessionTotal() > 0 || (float) ($booking->discount_amount ?? 0) > 0)
                            <div class="small text-secondary">Vé {{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ
                                @if ($booking->concessionTotal() > 0) · Đồ ăn {{ number_format($booking->concessionTotal(), 0, ',', '.') }} đ @endif
                                @if ((float) ($booking->discount_amount ?? 0) > 0) · Giảm {{ number_format((float) $booking->discount_amount, 0, ',', '.') }} đ @endif
                            </div>
                        @endif
                        <h4 class="text-warning mb-0">{{ number_format($booking->grandTotal(), 0, ',', '.') }} đ</h4>
                    </div>
                    @if ($booking->status === 'pending' && $booking->hold_expires_at)
                        <p class="small text-secondary mt-2">Giữ ghế đến {{ $booking->hold_expires_at->format('d/m/Y H:i:s') }}</p>
                    @endif
                </div>
            </div>

            @if ($booking->status === 'confirmed' && $booking->payment_status === 'paid' && $booking->customerRefundDeadline())
                <p class="small text-secondary mt-4 mb-0">
                    @if ($booking->customerRefundDeadline()->isFuture())
                        Bạn có thể tự hủy vé và hoàn tiền đến {{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}.
                    @else
                        Đã quá hạn tự hủy vé online ({{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}). Vui lòng liên hệ quầy vé nếu cần hỗ trợ.
                    @endif
                </p>
            @endif

            <div class="mt-4 d-flex flex-wrap gap-2">
                <a href="{{ route('bookings.history') }}" class="btn btn-outline-light">Lịch sử đặt vé</a>
                <a href="{{ route('showtimes.index') }}" class="btn btn-danger">Quay lại suất chiếu</a>
                @if ($booking->status === 'pending')
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy đơn đặt vé và giải phóng ghế đang giữ?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-light">Hủy giữ ghế</button>
                    </form>
                @elseif ($booking->status === 'confirmed' && $booking->payment_status === 'paid' && $booking->customerRefundDeadline()?->isFuture())
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy vé và yêu cầu hoàn tiền theo chính sách? Điểm thưởng của đơn sẽ bị thu hồi.')">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning" title="Tự hủy được đến {{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}">Hủy vé &amp; hoàn tiền</button>
                    </form>
                @endif
                @if ($booking->status === 'confirmed' && $booking->payment_status === 'paid')
                    <a href="{{ route('bookings.ticket-pdf', $booking) }}" class="btn btn-warning"><i class="bi bi-file-earmark-pdf"></i> Tải vé PDF</a>
                    @if ($booking->showtime->starts_at->isFuture())
                        <a href="{{ app(\App\Services\Ticket\CalendarInvite::class)->googleUrl($booking) }}" target="_blank" rel="noopener" class="btn btn-outline-light"><i class="bi bi-calendar-plus"></i> Thêm vào Google Lịch</a>
                        <a href="{{ route('bookings.calendar', $booking) }}" class="btn btn-outline-light" title="Dùng cho iPhone, Outlook và lịch trên máy tính"><i class="bi bi-calendar-event"></i> Lưu vào lịch điện thoại</a>
                    @endif
                    <form method="POST" action="{{ route('bookings.confirmation-email.resend', $booking) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-light">Gửi lại email xác nhận</button>
                    </form>
                @endif
            </div>
            @if ($booking->emailLogs->isNotEmpty())
                <div class="mt-3 small text-secondary">
                    <strong class="text-white">Lịch sử gửi email</strong>
                    <ul class="mb-0 ps-3">
                        @foreach ($booking->emailLogs as $log)
                            <li>
                                {{ $log->created_at->format('d/m/Y H:i') }} · {{ $log->kindLabel() }} ·
                                {{ ['queued' => 'Đang chờ gửi', 'sent' => 'Đã gửi', 'failed' => 'Gửi thất bại'][$log->status] ?? $log->status }}
                                đến {{ $log->recipient }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection