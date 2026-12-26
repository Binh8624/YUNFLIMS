@extends('layouts.app')

@section('title', 'Thông tin vé - YUNFLIMS')

@section('content')
@php
    $showtime = $booking->showtime;
    $movie = $showtime->movie;
    $startsAt = $showtime->starts_at->copy()->locale('vi');
    $isPaid = $booking->status === 'confirmed' && $booking->payment_status === 'paid';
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
            <img class="e-ticket-backdrop" src="{{ $movie->posterUrl() }}" alt="" aria-hidden="true">
            <img class="e-ticket-poster" src="{{ $movie->posterUrl() }}" alt="Áp phích phim {{ $movie->title }}" width="96" height="144">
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
            @php
                $foodItems = $booking->concessionOrders->where('status', '!=', 'cancelled')->flatMap(fn ($order) => $order->items);
            @endphp
            @if ($foodItems->isNotEmpty())
                <x-ui.info label="Bắp nước" icon="bi-cup-straw">{{ $foodItems->map(fn ($item) => $item->quantity.' × '.$item->product_name)->join(', ') }}</x-ui.info>
            @endif
            @php
                // Tiền của khách đang được trả lại / đã trả lại (hủy vé, hoặc tiền chuyển khoản đến sau khi đơn đã hủy).
                $moneyBack = $booking->refunds()
                    ->whereIn('status', [\App\Models\PaymentRefund::STATUS_REQUESTED, \App\Models\PaymentRefund::STATUS_PROCESSING, \App\Models\PaymentRefund::STATUS_SUCCEEDED])
                    ->latest('id')->first();
                [$payStateText, $payStateClass] = match (true) {
                    $booking->payment_status === 'paid' && $booking->payment_method === 'free' => ['Không cần thanh toán (đơn 0 đ)', 'text-success'],
                    $booking->payment_status === 'paid' => ['Đã thanh toán', 'text-success'],
                    $booking->status === 'pending' => ['Chưa thanh toán', 'text-warning'],
                    $moneyBack && $moneyBack->status === \App\Models\PaymentRefund::STATUS_SUCCEEDED => ['Đã trả lại tiền cho bạn', 'text-info'],
                    $moneyBack !== null => [$booking->paid_at ? 'Đã hủy, rạp đang trả lại tiền' : 'Tiền đến sau khi đơn đã hủy, rạp đang trả lại', 'text-warning'],
                    $booking->status === 'cancelled' => ['Đã hủy, chưa thanh toán', 'text-secondary'],
                    default => ['Chưa thanh toán', 'text-warning'],
                };
            @endphp
            <x-ui.info label="Phương thức thanh toán" icon="bi-wallet2">
                @if ($booking->payment_method)
                    {{ \App\Support\Labels::paymentMethod($booking->payment_method) }}
                @elseif ($moneyBack?->payment?->gateway)
                    {{ \App\Support\Labels::paymentMethod($moneyBack->payment->gateway) }}
                @else
                    Chưa thanh toán
                @endif
            </x-ui.info>
            <x-ui.info label="Trạng thái thanh toán" icon="bi-receipt">
                <span class="{{ $payStateClass }}">{{ $payStateText }}</span>
            </x-ui.info>
        </div>

        @if ($booking->bookingSeats->contains(fn ($bookingSeat) => ($bookingSeat->ticket_type ?? 'adult') !== 'adult'))
            <p class="small text-warning px-4 mb-3"><i class="bi bi-person-vcard me-1"></i>Đơn có vé ưu đãi: khi nhận vé tại quầy, nhân viên sẽ đối chiếu ảnh giấy tờ bạn đã tải lên (vé học sinh, sinh viên) hoặc xem tuổi của trẻ (vé trẻ em). Nhớ mang theo thẻ gốc.</p>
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
                <div class="e-ticket-qr-list mb-4">
                    <div class="e-ticket-qr" role="img" aria-label="Mã QR của đơn {{ $booking->booking_code }}">
                        {!! app(\App\Services\Ticket\CombinedTicketQr::class)->svg($booking) !!}
                        <div class="e-ticket-qr-seat">
                            {{ $booking->booking_code }}
                            <small>{{ $startsAt->format('H:i d/m') }} · {{ $showtime->room->name }} · Ghế {{ $booking->bookingSeats->map($seatLabelOf)->join(', ') }}</small>
                        </div>
                    </div>
                </div>
                <p class="e-ticket-qr-hint">
                    @if ($booking->tickets_printed_at)
                        <i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i>Bạn đã nhận vé giấy tại quầy lúc {{ $booking->tickets_printed_at->format('H:i d/m/Y') }}. Đưa vé giấy cho nhân viên soát vé ở cửa phòng chiếu.
                    @else
                        <i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>Đưa mã này ra quầy vé để nhận vé giấy (mỗi ghế một vé{{ $booking->concessionOrders->where('status', 'paid')->isNotEmpty() ? ', bắp nước một vé riêng' : '' }}), rồi cầm vé giấy vào phòng chiếu.
                    @endif
                    <span class="d-block small text-secondary">Một mã dùng cho cả đơn. Mẹo: tăng độ sáng màn hình để quét nhanh hơn.</span>
                </p>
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
            @php
                $waitingPayout = $booking->refunds()->where('status', \App\Models\PaymentRefund::STATUS_REQUESTED)
                    ->where('method', '!=', \App\Models\PaymentRefund::METHOD_GATEWAY)->first();
            @endphp
            @if ($waitingPayout)
                <p class="small text-warning mt-2 mb-0">{{ match (true) {
                    $booking->status === 'cancelled' => 'Vé đã hủy.',
                    $isPaid => 'Vé của bạn vẫn dùng được bình thường. Rạp nhận được thêm một khoản tiền chuyển dư cho đơn này.',
                    default => 'Rạp nhận được một khoản tiền chưa đúng số cần trả cho đơn này.',
                } }} Rạp đang chuẩn bị trả lại {{ number_format((float) $waitingPayout->amount, 0, ',', '.') }} đ cho bạn{{ $waitingPayout->method === \App\Models\PaymentRefund::METHOD_CASH ? ' bằng tiền mặt tại quầy' : ' bằng chuyển khoản' }}. Vui lòng liên hệ quầy vé nếu cần hỗ trợ.</p>
            @endif
            @if ($booking->status === 'pending' && $booking->hold_expires_at)
                <p class="small text-secondary mt-2 mb-0">Giữ ghế đến {{ $booking->hold_expires_at->format('d/m/Y H:i:s') }}</p>
            @endif

            @if ($isPaid && $booking->customerRefundDeadline())
                <p class="small text-secondary mt-3 mb-0">
                    @if (in_array($booking->payment_method, ['vietqr', 'cash_counter'], true))
                        Vé đã trả bằng {{ $booking->payment_method === 'vietqr' ? 'chuyển khoản ngân hàng' : 'tiền mặt tại quầy' }}. Muốn hủy vé, bạn vui lòng liên hệ quầy vé trước giờ chiếu để rạp trả lại tiền.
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
                @endif
                <a href="{{ route('bookings.history') }}" class="btn btn-outline-light">Vé của tôi</a>
                <a href="{{ route('showtimes.index') }}" class="btn btn-outline-light">Quay lại suất chiếu</a>
                @if ($booking->status === 'pending')
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy đơn đặt vé và giải phóng ghế đang giữ?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-light">Hủy giữ ghế</button>
                    </form>
                @elseif ($isPaid && in_array($booking->payment_method, ['vietqr', 'cash_counter'], true))
                    {{-- Rạp không biết tài khoản của khách nên không tự hoàn được: không hiện nút rồi lại từ chối. --}}
                @elseif ($isPaid && $booking->customerRefundDeadline()?->isFuture())
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy vé và yêu cầu hoàn tiền theo chính sách? Điểm thưởng của đơn sẽ bị thu hồi.')">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning" title="Tự hủy được đến {{ $booking->customerRefundDeadline()->format('H:i d/m/Y') }}">Hủy vé &amp; hoàn tiền</button>
                    </form>
                @endif
            </div>

            @php
                $confirmationEmail = $booking->emailLogs
                    ->where('type', \App\Models\EmailLog::TYPE_BOOKING_CONFIRMATION)
                    ->sortByDesc('id')
                    ->first();
            @endphp
            @if ($isPaid && $confirmationEmail)
                <div class="e-ticket-email mt-3 small" role="status">
                    @if ($confirmationEmail->status === \App\Models\EmailLog::STATUS_SENT)
                        <i class="bi bi-envelope-check text-success me-1" aria-hidden="true"></i>Đã gửi vé qua email tới <strong>{{ $confirmationEmail->recipient }}</strong> lúc {{ $confirmationEmail->sent_at?->format('H:i d/m/Y') }}.
                    @elseif ($confirmationEmail->status === \App\Models\EmailLog::STATUS_FAILED)
                        <i class="bi bi-envelope-exclamation text-warning me-1" aria-hidden="true"></i>Chưa gửi được email tới <strong>{{ $confirmationEmail->recipient }}</strong>. Vé trên trang này vẫn dùng bình thường.
                    @else
                        <i class="bi bi-envelope me-1" aria-hidden="true"></i>Đang gửi vé qua email tới <strong>{{ $confirmationEmail->recipient }}</strong>. Thư thường tới sau vài phút, nhớ xem cả mục Thư rác.
                    @endif
                    <form method="POST" action="{{ route('bookings.confirmation-email.resend', $booking) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-link btn-sm p-0 ms-1 align-baseline">Chưa nhận được email? Gửi lại</button>
                    </form>
                </div>
            @endif
        </div>
    </article>
</div>
@endsection
