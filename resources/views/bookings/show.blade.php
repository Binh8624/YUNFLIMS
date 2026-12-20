@extends('layouts.app')

@section('title', 'Thông tin vé - YUNFLIMS')

@section('content')
@php
    $showtime = $booking->showtime;
    $movie = $showtime->movie;
    $startsAt = $showtime->starts_at->copy()->locale('vi');
    $isPaid = $booking->status === 'confirmed' && $booking->payment_status === 'paid';
    // Vé trả bằng chuyển khoản: rạp không biết tài khoản của khách nên khách không tự hủy online được.
    $paidByTransfer = $booking->payment_method === \App\Services\Payment\BankTransferGateway::NAME;
    $awaitingRefund = $booking->payment_status === 'refunded'
        ? $booking->refunds()->where('status', \App\Models\PaymentRefund::STATUS_AWAITING_TRANSFER)->first()
        : null;
    $seatLabelOf = fn ($bookingSeat) => $bookingSeat->seat->seat_code ?? ($bookingSeat->seat->row_number . $bookingSeat->seat->seat_number);
    $hasConcessionOrDiscount = $booking->concessionTotal() > 0 || (float) ($booking->discount_amount ?? 0) > 0;
@endphp
<div class="container py-4 py-md-5">
    @if ($booking->status !== 'cancelled')
        <x-booking.steps :current="$booking->status === 'confirmed' ? 4 : 3" class="mx-auto ys-page-wide" />
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <article class="e-ticket">
        <header class="e-ticket-head">
            <img class="e-ticket-backdrop" src="{{ $movie->poster ?: 'https://placehold.co/300x450/1b1b22/e50914?text=YUNFLIMS' }}" alt="" aria-hidden="true">
            <img class="e-ticket-poster" src="{{ $movie->poster ?: 'https://placehold.co/300x450/1b1b22/e50914?text=YUNFLIMS' }}" alt="Áp phích phim {{ $movie->title }}" width="96" height="144">
            <div class="flex-grow-1 min-w-0">
                @if ($booking->status === 'confirmed')
                    <span class="e-ticket-status is-confirmed"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Vé đã xác nhận</span>
                @elseif ($booking->status === 'pending')
                    <span class="e-ticket-status is-pending"><i class="bi bi-hourglass-split" aria-hidden="true"></i>Vé chờ thanh toán</span>
                @else
                    <span class="e-ticket-status is-cancelled"><i class="bi bi-x-circle-fill" aria-hidden="true"></i>Vé đã hủy</span>
                @endif
                <h1 class="e-ticket-title">{{ $movie->title }}</h1>
                <div class="e-ticket-code">Mã đặt vé: <strong>{{ $booking->booking_code }}</strong></div>
            </div>
            @if ($booking->status === 'pending')
                <a href="{{ route('bookings.payment', $booking) }}" class="btn btn-red d-none d-md-inline-flex">Thanh toán ngay</a>
            @endif
        </header>

        <div class="e-ticket-grid">
            <x-ui.info label="Giờ chiếu" icon="bi-clock"><span class="ys-info-value is-big">{{ $startsAt->format('H:i') }}</span></x-ui.info>
            <x-ui.info label="Ngày" icon="bi-calendar3">{{ $startsAt->isoFormat('dddd, DD/MM/YYYY') }}</x-ui.info>
            <x-ui.info label="Rạp" icon="bi-geo-alt">{{ $showtime->room->cinema->name ?? 'YUNFLIMS' }}</x-ui.info>
            <x-ui.info label="Phòng" icon="bi-door-open">{{ $showtime->room->name }} · {{ $showtime->format?->name ?? $showtime->room->format?->name ?? '2D' }}</x-ui.info>
            <x-ui.info label="Ghế" icon="bi-grid-3x3-gap" class="e-ticket-seats">
                <span class="d-flex flex-wrap gap-1 mt-1">
                    @foreach ($booking->bookingSeats as $bookingSeat)
                        <span class="ys-seat-chip">{{ $seatLabelOf($bookingSeat) }}@if (($bookingSeat->ticket_type ?? 'adult') !== 'adult') · {{ \App\Services\TicketTypePricing::label($bookingSeat->ticket_type) }}@endif</span>
                    @endforeach
                </span>
            </x-ui.info>
            <x-ui.info label="Phương thức thanh toán" icon="bi-wallet2">
                @if ($booking->payment_method)
                    {{ \App\Support\Labels::paymentMethod($booking->payment_method) }}
                @else
                    Chưa thanh toán
                @endif
            </x-ui.info>
            <x-ui.info label="Trạng thái thanh toán" icon="bi-receipt">
                @if ($awaitingRefund)
                    <span class="text-warning">Rạp đang chuyển trả {{ number_format((float) $awaitingRefund->amount, 0, ',', '.') }} đ cho bạn</span>
                @else
                    <span class="{{ $booking->payment_status === 'paid' ? 'text-success' : 'text-warning' }}">{{ in_array($booking->payment_status, ['paid', 'refunded'], true) ? \App\Support\Labels::paymentStatus($booking->payment_status) : 'Chưa thanh toán' }}</span>
                @endif
            </x-ui.info>
        </div>

        @if ($booking->bookingSeats->contains(fn ($bookingSeat) => ($bookingSeat->ticket_type ?? 'adult') !== 'adult'))
            <p class="small text-warning px-4 mb-3"><i class="bi bi-person-vcard me-1"></i>Đơn có vé ưu đãi: mang theo thẻ học sinh, sinh viên, căn cước hoặc giấy tờ chứng minh tuổi để xuất trình khi vào phòng chiếu.</p>
        @endif

        <div class="e-ticket-divider" aria-hidden="true"></div>

        <div class="e-ticket-body">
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

            @if ($booking->status === 'confirmed' && $booking->bookingSeats->isNotEmpty())
                <p class="e-ticket-qr-hint">
                    <i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>Mã QR riêng cho từng ghế. Đưa mã cho nhân viên soát vé ở cửa phòng chiếu
                    <span class="d-block small text-secondary">Mẹo: tăng độ sáng màn hình để quét nhanh hơn.@if ($booking->bookingSeats->count() > 1)<span class="d-md-none"> Vuốt ngang để xem mã của ghế tiếp theo.</span>@endif</span>
                </p>
                <div class="e-ticket-qr-list mb-4">
                    @foreach ($booking->bookingSeats as $bookingSeat)
                        @if ($bookingSeat->ticket_code)
                            <div class="e-ticket-qr" role="img" aria-label="Mã QR vé ghế {{ $seatLabelOf($bookingSeat) }}">
                                {!! $bookingSeat->qrSvg() !!}
                                <div class="e-ticket-qr-seat">
                                    Ghế {{ $seatLabelOf($bookingSeat) }}
                                    <small>{{ $startsAt->format('H:i d/m') }} · {{ $showtime->room->name }}</small>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif

            <div class="e-ticket-money">
                <div>
                    <div class="small text-secondary">Tổng tiền</div>
                    @if ($hasConcessionOrDiscount)
                        <div class="small text-secondary">Vé {{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ
                            @if ($booking->concessionTotal() > 0) · Đồ ăn {{ number_format($booking->concessionTotal(), 0, ',', '.') }} đ @endif
                            @if ((float) ($booking->discount_amount ?? 0) > 0) · Giảm {{ number_format((float) $booking->discount_amount, 0, ',', '.') }} đ @endif
                        </div>
                    @endif
                </div>
                <strong>{{ number_format($booking->grandTotal(), 0, ',', '.') }} đ</strong>
            </div>
            @if ($booking->status === 'pending' && $booking->hold_expires_at)
                <p class="small text-secondary mt-2 mb-0">Giữ ghế đến {{ $booking->hold_expires_at->format('d/m/Y H:i:s') }}</p>
            @endif

            @if ($isPaid && $booking->customerRefundDeadline())
                <p class="small text-secondary mt-3 mb-0">
                    @if ($paidByTransfer)
                        Vé trả bằng chuyển khoản không tự hủy online được. Muốn hủy vé, vui lòng liên hệ quầy vé để rạp chuyển trả tiền cho bạn.
                    @elseif ($booking->customerRefundDeadline()->isFuture())
                        Bạn có thể tự hủy vé và hoàn tiền đến {{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}.
                    @else
                        Đã quá hạn tự hủy vé online ({{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}). Vui lòng liên hệ quầy vé nếu cần hỗ trợ.
                    @endif
                </p>
            @endif

            <div class="e-ticket-actions">
                @if ($booking->status === 'pending')
                    <a href="{{ route('bookings.payment', $booking) }}" class="btn btn-red">Thanh toán ngay</a>
                @endif
                @if ($isPaid)
                    <a href="{{ route('bookings.ticket-pdf', $booking) }}" class="btn btn-warning"><i class="bi bi-file-earmark-pdf"></i> Tải vé PDF</a>
                    @if ($showtime->starts_at->isFuture())
                        <a href="{{ app(\App\Services\Ticket\CalendarInvite::class)->googleUrl($booking) }}" target="_blank" rel="noopener" class="btn btn-outline-light"><i class="bi bi-calendar-plus"></i> Thêm vào Google Lịch</a>
                        <a href="{{ route('bookings.calendar', $booking) }}" class="btn btn-outline-light" title="Dùng cho iPhone, Outlook và lịch trên máy tính"><i class="bi bi-calendar-event"></i> Lưu vào lịch điện thoại</a>
                    @endif
                    <form method="POST" action="{{ route('bookings.confirmation-email.resend', $booking) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-light">Gửi lại email xác nhận</button>
                    </form>
                @endif
                <a href="{{ route('bookings.history') }}" class="btn btn-outline-light">Vé của tôi</a>
                <a href="{{ route('showtimes.index') }}" class="btn btn-outline-light">Quay lại suất chiếu</a>
                @if ($booking->status === 'pending')
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy đơn đặt vé và giải phóng ghế đang giữ?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-light">Hủy giữ ghế</button>
                    </form>
                @elseif ($isPaid && ! $paidByTransfer && $booking->customerRefundDeadline()?->isFuture())
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy vé và yêu cầu hoàn tiền theo chính sách? Điểm thưởng của đơn sẽ bị thu hồi.')">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning" title="Tự hủy được đến {{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}">Hủy vé &amp; hoàn tiền</button>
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
    </article>
</div>
@endsection
