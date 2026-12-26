@extends('layouts.manage')

@section('title', 'Chi tiết đơn ' . $booking->booking_code . ' - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><h1 class="h2 fw-bold mb-1 text-break">Đơn {{ $booking->booking_code }}</h1><p class="text-secondary mb-0">Tạo lúc {{ $booking->created_at->format('d/m/Y H:i') }}</p></div>
        {{-- Quay lại đúng trang danh sách (bộ lọc, trang) vừa mở; vào từ nơi khác hoặc sau khi hủy đơn thì về danh sách đơn. --}}
        @php
            $listUrl = route('admin.bookings.index');
            $previous = url()->previous();
            $listQuery = request()->only(['search', 'status', 'payment_status', 'show_cancelled', 'page']);
            $backUrl = $listQuery === [] && str_starts_with($previous, $listUrl) && ! str_starts_with($previous, $listUrl.'/')
                ? $previous
                : route('admin.bookings.index', $listQuery);
        @endphp
        <a href="{{ $backUrl }}" class="btn btn-outline-light position-relative ys-z-2">Quay lại danh sách đơn</a>
    </div>
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <div class="row g-3">
        <div class="col-lg-7"><div class="card bg-dark border-secondary h-100"><div class="card-body p-4">
            <h2 class="h5 mb-3">Thông tin vé</h2>
            <div class="row g-3">
                <div class="col-sm-6"><span class="text-secondary">Khách hàng</span><div>{{ $booking->customer_name ?? $booking->user?->name ?? 'Khách tại quầy' }} ({{ $booking->customer_phone ?? $booking->user?->phone ?? '—' }} · {{ $booking->user?->email ?? '—' }})</div></div>
                <div class="col-sm-6"><span class="text-secondary">Nhân viên bán</span><div>{{ $booking->seller?->name ?? 'Đặt trực tuyến' }}</div></div>
                <div class="col-sm-6"><span class="text-secondary">Phim</span><div>{{ $booking->showtime->movie->title }}</div></div>
                <div class="col-sm-6"><span class="text-secondary">Rạp / phòng</span><div>{{ $booking->showtime->room->cinema->name }} / {{ $booking->showtime->room->name }}</div></div>
                <div class="col-sm-6"><span class="text-secondary">Suất chiếu</span><div>{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}{{ $booking->showtime->is_special ? ' · Suất đặc biệt' : '' }}</div></div>
                <div class="col-sm-6"><span class="text-secondary">Trạng thái vé</span><div>{{ \App\Support\Labels::ticketStatus($booking->ticket_status) }}</div></div>
            </div>
            @php($foodOrders = $booking->concessionOrders->where('status', '!=', 'cancelled'))
            @if ($foodOrders->isNotEmpty())
                <h3 class="h6 mt-4">Combo / đồ ăn kèm</h3>
                <table class="table table-dark table-sm mb-0"><thead><tr><th>Món</th><th>SL</th><th>Thành tiền</th><th>Trạng thái</th></tr></thead><tbody>
                    @foreach ($foodOrders as $order)
                        @foreach ($order->items as $item)
                            <tr><td>{{ $item->product_name }}</td><td>{{ $item->quantity }}</td><td>{{ number_format((float) $item->line_total, 0, ',', '.') }} đ</td><td>{{ \App\Support\Labels::fulfillmentStatus($order->fulfillment_status) }}</td></tr>
                        @endforeach
                    @endforeach
                </tbody></table>
            @endif
            <hr class="border-secondary">
            <h3 class="h6">Ghế và giá</h3>
            <div class="table-responsive"><table class="table table-dark table-sm align-middle"><thead><tr><th>Ghế</th><th>Loại ghế</th><th>Loại vé</th><th>Giá</th></tr></thead><tbody>
                @foreach ($booking->bookingSeats as $bookingSeat)<tr><td>{{ $bookingSeat->seat->seat_code }}</td><td>{{ \App\Support\Labels::seatType($bookingSeat->seat->seat_type) }}</td><td>{{ \App\Services\TicketTypePricing::label($bookingSeat->ticket_type) }}</td><td>{{ number_format((float) $bookingSeat->price, 0, ',', '.') }} đ</td></tr>@endforeach
            </tbody><tfoot><tr><th colspan="2">Tiền vé</th><th>{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</th></tr>@if ($booking->concessionTotal() > 0)<tr><th colspan="2">Tiền đồ ăn</th><th>{{ number_format($booking->concessionTotal(), 0, ',', '.') }} đ</th></tr>@endif @if ((float) ($booking->discount_amount ?? 0) > 0)<tr><th colspan="2">Giảm giá</th><th>−{{ number_format((float) $booking->discount_amount, 0, ',', '.') }} đ</th></tr>@endif<tr><th colspan="2">Tổng thanh toán</th><th class="text-warning">{{ number_format($booking->grandTotal(), 0, ',', '.') }} đ</th></tr>@php($proofExtraPaid = (float) $booking->bookingSeats->whereNotNull('proof_extra_collected_at')->sum('proof_extra_amount'))@if ($proofExtraPaid > 0)<tr><th colspan="2">Thu thêm tại quầy (sai vé ưu đãi)</th><th>{{ number_format($proofExtraPaid, 0, ',', '.') }} đ</th></tr><tr><th colspan="2">Tổng khách đã trả</th><th class="text-warning">{{ number_format($booking->grandTotal() + $proofExtraPaid, 0, ',', '.') }} đ</th></tr>@endif</tfoot></table></div>
        </div></div></div>
        <div class="col-lg-5"><div class="card bg-dark border-secondary h-100"><div class="card-body p-4">
            <h2 class="h5 mb-3">Thanh toán</h2>
            <dl class="row">
                <dt class="col-5 text-secondary">Trạng thái đơn</dt><dd class="col-7">{{ \App\Support\Labels::bookingStatus($booking->status) }}</dd>
                <dt class="col-5 text-secondary">Trạng thái tiền</dt><dd class="col-7">{{ \App\Support\Labels::paymentStatus($booking->payment_status) }}
                    @if ($booking->refunds()->waitingManualPayout()->exists())
                        <div class="small text-warning">Rạp chưa trả tiền lại cho khách. <a href="{{ route('staff.refunds.index') }}" class="link-warning">Xem mục Trả tiền cho khách</a></div>
                    @endif
                </dd>
                <dt class="col-5 text-secondary">Phương thức</dt><dd class="col-7">{{ \App\Support\Labels::paymentMethod($booking->payment_method) }}</dd>
                <dt class="col-5 text-secondary">Mã giao dịch</dt><dd class="col-7 text-break">{{ $booking->payment_reference ?: '—' }}</dd>
                <dt class="col-5 text-secondary">Thời điểm trả</dt><dd class="col-7">{{ $booking->paid_at?->format('d/m/Y H:i') ?? '—' }}</dd>
            </dl>
            @if ($booking->status === 'pending' && $booking->payment_status !== 'paid')
                <form method="POST" action="{{ route('admin.bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy đơn đặt vé đang chờ này?')">@csrf @method('PATCH')<button class="btn btn-danger">Hủy đơn chờ thanh toán</button></form>
            @elseif ($booking->isPaid())
                <form method="POST" action="{{ route('admin.bookings.cancel', $booking) }}" class="vstack gap-2" onsubmit="return confirm('Hủy vé và hoàn tiền cho khách?')">
                    @csrf @method('PATCH')
                    <label for="cancel-reason" class="form-label small text-secondary mb-0">Lý do hủy và hoàn tiền</label>
                    <textarea id="cancel-reason" name="reason" rows="2" maxlength="500" class="form-control" required>{{ old('reason') }}</textarea>
                    @error('reason')<div class="text-danger small">{{ $message }}</div>@enderror
                    @if ($booking->showtime?->canBeCancelledForIncident())
                        <div class="form-check small">
                            <input class="form-check-input" type="checkbox" name="incident" value="1" id="cancel-incident" @checked(old('incident'))>
                            <label class="form-check-label" for="cancel-incident">Suất chiếu gặp sự cố: hoàn tiền dù khách đã soát vé vào phòng hoặc đã nhận đồ ăn</label>
                        </div>
                    @endif
                    @error('booking')<div class="text-danger small">{{ $message }}</div>@enderror
                    <button class="btn btn-outline-danger">Hủy vé và hoàn tiền</button>
                </form>
            @endif
        </div></div></div>
    </div>

    <div class="card bg-dark text-white border-secondary mt-4"><div class="card-body p-4">
        <div class="row g-4 align-items-start">
            <div class="col-md-auto text-center">
                <div class="bg-white rounded p-2 d-inline-block combined-qr ys-qr-box">{!! $combinedQrSvg !!}</div>
                <style>.combined-qr svg { display: block; width: 100%; height: auto; }</style>
                <div class="small text-secondary mt-2">Mã QR tổng hợp · {{ $booking->booking_code }}</div>
            </div>
            <div class="col-md">
                <h2 class="h5">Mã QR tổng hợp của đơn</h2>
                <p class="small text-secondary">Một mã chứa thông tin rạp, phim, suất chiếu, ghế và giá, combo đi kèm, tổng tiền. Khi quét ở trang Soát QR, hệ thống tự tách thành <strong>vé xem phim</strong> và <strong>vé đồ ăn</strong>, mỗi loại ghi nhận riêng và chống quét lại.</p>
                <pre class="small bg-black border border-secondary rounded p-3 mb-0 ys-pre-wrap">{{ $combinedQrText }}</pre>
            </div>
        </div>
    </div></div>

    <div class="row g-4 mt-1">
        <div class="col-lg-7">
            <div class="card bg-dark text-white border-secondary"><div class="card-body">
                <h2 class="h6">Giao dịch thanh toán online</h2>
                @forelse ($booking->payments as $payment)
                    <div class="d-flex justify-content-between border-bottom border-secondary py-2 small">
                        <span>{{ $payment->created_at->format('d/m/Y H:i') }} · {{ \App\Support\Labels::paymentMethod($payment->gateway) }} · {{ $payment->order_ref }}
                            @if ($payment->transaction_code) · mã cổng {{ $payment->transaction_code }} @endif</span>
                        <span>
                            {{ number_format((float) $payment->amount, 0, ',', '.') }} đ · {{ \App\Support\Labels::transactionStatus($payment->status) }}
                            @if (($payment->gateway_response['late_success'] ?? false) && ! $booking->isPaid())
                                <span class="badge bg-danger ms-1">Tiền về sau khi đơn hết hạn, cần hoàn tiền</span>
                            @endif
                        </span>
                    </div>
                @empty
                    <p class="small text-secondary mb-0">Không có giao dịch online.</p>
                @endforelse
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card bg-dark text-white border-secondary"><div class="card-body">
                <h2 class="h6">Lịch sử email</h2>
                @forelse ($booking->emailLogs as $log)
                    <div class="border-bottom border-secondary py-2 small">
                        {{ $log->created_at->format('d/m/Y H:i') }} · {{ $log->kindLabel() }} · {{ \App\Support\Labels::emailStatus($log->status) }} · {{ $log->recipient }}
                        @if ($log->error)
                            <div class="text-danger">{{ $log->friendlyError() }}</div>
                            @if ($log->friendlyError() !== $log->error)
                                <details class="small text-secondary"><summary>Chi tiết cho kỹ thuật viên</summary>{{ \Illuminate\Support\Str::limit($log->error, 300) }}</details>
                            @endif
                        @endif
                    </div>
                @empty
                    <p class="small text-secondary mb-0">Chưa gửi email nào.</p>
                @endforelse
                @if ($booking->isPaid() && $booking->user?->email)
                    <form method="POST" action="{{ route('admin.bookings.resend-email', $booking) }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-light"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Gửi lại email vé cho khách</button>
                    </form>
                @endif
                @if ($booking->status === 'cancelled')
                    <p class="small text-secondary mt-3 mb-0">Hủy lúc {{ $booking->cancelled_at?->format('d/m/Y H:i') ?? '—' }} bởi {{ $booking->canceller?->name ?? 'hệ thống' }}. Lý do: {{ $booking->cancel_reason ?: '—' }}</p>
                @endif
            </div></div>
        </div>
    </div>
</div>
@endsection
