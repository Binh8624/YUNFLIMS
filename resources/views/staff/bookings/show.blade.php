@extends('layouts.manage')

@section('title', 'Chi tiết vé - YUNFLIMS')

@section('content')
<div class="container py-4">
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <article class="card bg-dark text-white border-secondary mx-auto ys-page-wide" id="staff-ticket">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <span class="hero-kicker">VÉ XEM PHIM</span>
                    <h1 class="h3 mt-2 text-break">{{ $booking->booking_code }}</h1>
                    <p class="text-secondary">Tạo lúc {{ $booking->created_at->format('d/m/Y H:i') }} · Nhân viên: {{ $booking->seller?->name ?? 'Đặt trực tuyến' }}</p>
                </div>
                <div class="text-end">
                    <span class="badge {{ $booking->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                        {{ $booking->payment_status === 'paid' ? 'Đã thanh toán' : 'Chưa thanh toán' }}
                    </span>
                    <div class="mt-2 small {{ $booking->ticket_status === 'used' ? 'text-warning' : 'text-success' }}">
                        {{ ['used' => 'Đã soát toàn bộ vé', 'partial' => 'Đã soát một phần vé', 'cancelled' => 'Đã hủy vé'][$booking->ticket_status] ?? 'Chưa soát vé' }}
                    </div>
                </div>
            </div>

            <div class="row g-4 mt-2">
                <div class="col-md-8">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Khách hàng</dt><dd class="col-sm-8">{{ $booking->customerDisplayName() }}</dd>
                        <dt class="col-sm-4">Điện thoại</dt><dd class="col-sm-8">{{ $booking->customer_phone ?? '—' }}</dd>
                        <dt class="col-sm-4">Phim</dt><dd class="col-sm-8">{{ $booking->showtime->movie->title }}</dd>
                        <dt class="col-sm-4">Rạp / phòng</dt><dd class="col-sm-8">{{ $booking->showtime->room->cinema->name }} / {{ $booking->showtime->room->name }}</dd>
                        <dt class="col-sm-4">Suất chiếu</dt><dd class="col-sm-8">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</dd>
                        <dt class="col-sm-4">Tiền vé</dt><dd class="col-sm-8">{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</dd>
                        @if ($booking->concessionTotal() > 0)
                            <dt class="col-sm-4">Tiền đồ ăn</dt><dd class="col-sm-8">{{ number_format($booking->concessionTotal(), 0, ',', '.') }} đ</dd>
                        @endif
                        @if ((float) ($booking->discount_amount ?? 0) > 0)
                            <dt class="col-sm-4">Giảm giá</dt><dd class="col-sm-8">−{{ number_format((float) $booking->discount_amount, 0, ',', '.') }} đ</dd>
                        @endif
                        <dt class="col-sm-4">Tổng thanh toán</dt><dd class="col-sm-8 text-warning fw-bold">{{ number_format($booking->grandTotal(), 0, ',', '.') }} đ</dd>
                    </dl>
                    <div class="table-responsive mt-3">
                        <table class="table table-dark table-sm align-middle staff-seat-table">
                            <thead><tr><th>Ghế</th><th>Mã vé</th><th class="text-end">Giá</th><th>Trạng thái</th><th>Soát</th></tr></thead>
                            <tbody>
                                @foreach ($booking->bookingSeats as $bookingSeat)
                                    <tr>
                                        <td>{{ $bookingSeat->seat->seat_code ?: $bookingSeat->seat->row_number.$bookingSeat->seat->seat_number }}@if (($bookingSeat->ticket_type ?? 'adult') !== 'adult')<div class="small text-warning">Vé {{ \App\Services\TicketTypePricing::label($bookingSeat->ticket_type) }}</div>@endif</td>
                                        <td class="ticket-code">{{ $bookingSeat->ticket_code ?? '—' }}</td>
                                        <td class="text-end">{{ number_format((float) $bookingSeat->price, 0, ',', '.') }} đ</td>
                                        <td>{{ ['available' => 'Chưa soát', 'used' => 'Đã soát', 'cancelled' => 'Đã hủy'][$bookingSeat->ticket_status] ?? $bookingSeat->ticket_status }}</td>
                                        <td>{{ $bookingSeat->checker?->name ?? '—' }}@if ($bookingSeat->ticket_used_at)<div class="small text-secondary">{{ $bookingSeat->ticket_used_at->format('d/m H:i') }}</div>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($booking->concessionOrders->isNotEmpty())
                        <h2 class="h5 mt-4">Đồ ăn kèm</h2>
                        @foreach ($booking->concessionOrders as $order)
                            @foreach ($order->items as $item)
                                <div class="d-flex justify-content-between border-bottom border-secondary py-2">
                                    <span>{{ $item->product_name }} × {{ $item->quantity }}</span>
                                    <span>{{ number_format((float) $item->line_total, 0, ',', '.') }} đ</span>
                                </div>
                            @endforeach
                        @endforeach
                    @endif
                </div>
                <div class="col-md-4 text-center">
                    <p class="small text-secondary mt-2">Mã QR chung của đơn</p>
                    <div class="bg-white p-2 rounded d-inline-block staff-combined-qr">{!! app(\App\Services\Ticket\CombinedTicketQr::class)->svg($booking, 220) !!}</div>
                    <div class="small mt-1">{{ $booking->booking_code }}</div>
                    <div class="small mt-1 {{ $booking->tickets_printed_at ? 'text-success' : 'text-warning' }}">
                        {{ $booking->tickets_printed_at ? 'Đã in vé giấy lúc '.$booking->tickets_printed_at->format('H:i d/m') : 'Chưa in vé giấy' }}
                    </div>
                    <p class="fw-bold mt-3">Tổng thanh toán: {{ number_format($booking->grandTotal(), 0, ',', '.') }} đ</p>
                </div>
            </div>
        </div>
    </article>

    <div class="d-flex flex-wrap gap-2 justify-content-center mt-3 no-print">
        <a href="{{ route('staff.bookings.index', request()->query()) }}" class="btn btn-outline-light">Quay lại danh sách</a>
        @if ($booking->isPaid())
            <a href="{{ route('staff.bookings.issue', $booking) }}" class="btn btn-danger"><i class="bi bi-printer"></i> {{ $booking->tickets_printed_at ? 'In lại vé giấy' : 'In vé giấy' }}</a>
            <a href="{{ route('staff.bookings.receipt', $booking) }}" target="_blank" class="btn btn-outline-light"><i class="bi bi-printer"></i> In hóa đơn</a>
            <a href="{{ route('staff.bookings.ticket-pdf', $booking) }}" class="btn btn-outline-warning"><i class="bi bi-file-earmark-pdf"></i> Tải vé PDF</a>
        @endif
    </div>
    @if ($booking->status === 'pending' && $booking->payment_status === 'pending')
        <form method="POST" action="{{ route('staff.bookings.cancel', [$booking, ...request()->query()]) }}" class="card bg-dark border-secondary mx-auto mt-3 no-print ys-page-medium" onsubmit="return confirm('Hủy đơn chưa thanh toán này và trả ghế?')">
            @csrf
            <div class="card-body">
                <label for="cancel-reason" class="form-label">Lý do hủy đơn chờ thanh toán <span class="text-danger">*</span></label>
                <textarea id="cancel-reason" name="reason" class="form-control @error('reason') is-invalid @enderror" rows="2" maxlength="500" required>{{ old('reason') }}</textarea>
                @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <button class="btn btn-outline-warning mt-2" type="submit">Hủy đơn chờ</button>
            </div>
        </form>
    @endif
    @if ($booking->isPaid())
        <div class="alert alert-secondary mx-auto mt-3 no-print ys-page-medium" data-refund-hint>
            Khách muốn hủy vé và lấy lại tiền?
            @can('manage-bookings')
                <a href="{{ route('admin.bookings.show', $booking) }}" class="alert-link">Mở đơn ở mục Đơn đặt vé</a> rồi bấm "Hủy vé và hoàn tiền".
            @else
                Chỉ quản lý rạp hoặc admin làm được: hãy nhờ quản lý mở đơn <strong>{{ $booking->booking_code }}</strong> ở mục Đơn đặt vé. Sau đó khoản tiền hiện ở mục "Trả tiền cho khách" để bạn trả cho khách.
            @endcan
        </div>
    @endif
    @if ($booking->status === 'cancelled')
        <div class="alert alert-secondary mx-auto mt-3 ys-page-medium">
            Đơn đã hủy lúc {{ $booking->cancelled_at?->format('d/m/Y H:i') ?? '—' }}
            bởi {{ $booking->canceller?->name ?? 'hệ thống' }}.
            Lý do: {{ $booking->cancel_reason ?: '—' }}
        </div>
    @endif
    @if (session('print_tickets') && $booking->tickets_printed_at)
        <script>window.addEventListener('load', () => window.open(@json(route('staff.bookings.tickets', $booking)), '_blank'));</script>
    @endif
</div>

<style>
    @media print {
        body { background: #fff !important; color: #000 !important; }
        body * { visibility: hidden; }
        #staff-ticket, #staff-ticket * { visibility: visible; }
        #staff-ticket { position: absolute; inset: 0; width: 100%; max-width: none !important; border: 0 !important; color: #000 !important; background: #fff !important; }
        #staff-ticket .text-secondary { color: #444 !important; }
        .no-print { display: none !important; }
    }
</style>
@endsection
