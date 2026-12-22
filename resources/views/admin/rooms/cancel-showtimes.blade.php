@extends('layouts.manage')

@section('title', 'Hủy suất chiếu của phòng - YUNFLIMS')

@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.').'đ';
@endphp

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">{{ $incident ? 'Hủy suất đang chiếu vì sự cố' : ($single ? 'Hủy một suất chiếu' : 'Hủy suất chiếu') }}: {{ $room->name }}</h1>
            <p class="text-secondary mb-0">{{ $room->cinema->name }} · Dùng khi phòng gặp sự cố (hỏng máy chiếu, mất điện, sửa chữa...).</p>
        </div>
        <a href="{{ route('admin.rooms.index') }}" class="btn btn-outline-light">Quay lại phòng chiếu</a>
    </div>

    @if ($result)
        <div class="alert {{ empty($result['failures']) ? 'alert-success' : 'alert-warning' }}" data-cancel-result>
            <div class="fw-bold mb-1">Đã hủy {{ $result['showtime_count'] }} suất chiếu.</div>
            <div>Đã hoàn tiền {{ $result['refunded_count'] }} đơn, tổng {{ $money($result['refunded_total']) }}. Đã gửi email báo cho {{ $result['emails_queued'] }} khách.</div>
            @if (($result['manual_count'] ?? 0) > 0)
                <div class="mt-1">Trong đó {{ $result['manual_count'] }} đơn khách trả tiền mặt hoặc chuyển khoản: rạp cần tự trả tiền cho khách. Danh sách nằm ở mục <a href="{{ route('staff.refunds.index') }}">Trả tiền cho khách</a>.</div>
            @endif
            @if ($result['released_count'] > 0)
                <div>Đã hủy {{ $result['released_count'] }} đơn đang chờ thanh toán và trả lại ghế.</div>
            @endif
            @if (! empty($result['failures']))
                <div class="fw-bold mt-3">{{ count($result['failures']) }} đơn chưa hoàn tiền được, cần quầy xử lý tay:</div>
                <ul class="mb-0">
                    @foreach ($result['failures'] as $failure)
                        <li>
                            <a href="{{ route('admin.bookings.show', $failure['booking_id']) }}" class="alert-link">{{ $failure['booking_code'] }}</a>
                            ({{ $failure['showtime'] }}): {{ $failure['message'] }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @if ($incident)
        <div class="alert alert-warning" data-incident-showtime>
            <div class="fw-bold">Suất <strong>{{ $single->movie->title }}</strong> lúc {{ $single->starts_at->format('H:i d/m/Y') }} đã bắt đầu chiếu.</div>
            <div>Chỉ dùng khi suất gặp sự cố (hỏng máy chiếu, mất điện...). Mọi đơn đã thanh toán đều được hoàn tiền, kể cả khách đã soát vé vào phòng và đồ ăn đã nhận.</div>
        </div>
    @elseif ($single)
        <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2" data-single-showtime>
            <div>Chỉ hủy một suất: <strong>{{ $single->movie->title }}</strong> lúc {{ $single->starts_at->format('H:i d/m/Y') }}.</div>
            <a href="{{ route('admin.rooms.cancel-showtimes', $room) }}" class="btn btn-sm btn-outline-dark">Hủy nhiều suất của phòng</a>
        </div>
    @elseif ($invalidSingle)
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" data-invalid-showtime>
            <div>Suất chiếu đã chọn đã bị hủy, không thuộc phòng này hoặc đã chiếu xong quá {{ \App\Models\Showtime::INCIDENT_REFUND_DAYS }} ngày nên không hủy được nữa.</div>
            <a href="{{ route('admin.rooms.cancel-showtimes', $room) }}" class="btn btn-sm btn-outline-dark">Xem các suất sắp tới của phòng</a>
        </div>
    @endif

    @unless ($invalidSingle)
    @unless ($single)
    <div class="card bg-dark border-secondary mb-4">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">1. Chọn khoảng ngày</h2>
            <form method="GET" action="{{ route('admin.rooms.cancel-showtimes', $room) }}" class="row g-3 align-items-end">
                <div class="col-sm-4 col-lg-3">
                    <label class="form-label" for="from">Từ ngày</label>
                    <input type="date" id="from" name="from" class="form-control" value="{{ $from->toDateString() }}" min="{{ now(config('app.timezone'))->toDateString() }}">
                </div>
                <div class="col-sm-4 col-lg-3">
                    <label class="form-label" for="to">Đến ngày</label>
                    <input type="date" id="to" name="to" class="form-control" value="{{ $to?->toDateString() }}" min="{{ now(config('app.timezone'))->toDateString() }}">
                    <div class="form-text">Để trống: hủy tất cả suất sắp tới.</div>
                </div>
                <div class="col-auto d-flex flex-wrap gap-2">
                    <button class="btn btn-outline-light">Xem danh sách</button>
                    <a href="{{ route('admin.rooms.cancel-showtimes', [$room, 'from' => now(config('app.timezone'))->toDateString(), 'to' => now(config('app.timezone'))->toDateString()]) }}" class="btn btn-outline-warning">Chỉ hôm nay</a>
                </div>
            </form>
        </div>
    </div>
    @endunless

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="card bg-dark border-secondary h-100"><div class="card-body"><div class="text-secondary small">Suất chiếu sẽ hủy</div><div class="h3 fw-bold mb-0" data-stat="showtimes">{{ $preview['showtime_count'] }}</div><div class="small text-secondary">{{ $preview['empty_showtime_count'] }} suất chưa có ai đặt</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card bg-dark border-secondary h-100"><div class="card-body"><div class="text-secondary small">Vé đã bán</div><div class="h3 fw-bold mb-0" data-stat="tickets">{{ $preview['ticket_count'] }}</div><div class="small text-secondary">trong {{ $preview['paid_booking_count'] }} đơn</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card bg-dark border-secondary h-100"><div class="card-body"><div class="text-secondary small">Tiền phải hoàn</div><div class="h3 fw-bold text-warning mb-0" data-stat="refund">{{ $money($preview['refund_total']) }}</div><div class="small text-secondary">gồm cả đồ ăn mua kèm</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card bg-dark border-secondary h-100"><div class="card-body"><div class="text-secondary small">Đơn đang chờ thanh toán</div><div class="h3 fw-bold mb-0">{{ $preview['pending_booking_count'] }}</div><div class="small text-secondary">sẽ bị hủy, trả lại ghế</div></div></div></div>
    </div>

    @if ($preview['showtime_count'] === 0)
        <div class="alert alert-secondary">{{ $single ? 'Suất chiếu này không còn hủy được.' : 'Phòng này không có suất chiếu sắp tới nào trong khoảng ngày đã chọn.' }}</div>
    @else
        <div class="card bg-dark border-secondary mb-4">
            <div class="table-responsive">
                <table class="table table-cards table-dark table-hover align-middle mb-0">
                    <thead><tr><th>Giờ chiếu</th><th>Phim</th><th>Vé đã bán</th><th>Tiền phải hoàn</th><th>Đơn chờ thanh toán</th></tr></thead>
                    <tbody>
                        @foreach ($preview['showtimes'] as $row)
                            <tr>
                                <td>{{ $row['showtime']->starts_at->format('H:i d/m/Y') }}</td>
                                <td>{{ $row['showtime']->movie->title }}</td>
                                <td>{{ $row['tickets'] }}</td>
                                <td>{{ $money($row['refund']) }}</td>
                                <td>{{ $row['pending_bookings'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card bg-dark border-danger">
            <div class="card-body">
                <h2 class="h5 fw-bold mb-3">{{ $single ? 'Xác nhận hủy suất' : '2. Xác nhận hủy' }}</h2>
                <ul class="text-secondary small">
                    @if ($incident)
                        <li>Suất này được đánh dấu đã hủy; máy soát vé ngừng cho vào phòng.</li>
                        <li>Mọi đơn đã thanh toán được hoàn tiền, kể cả vé đã soát.</li>
                    @endif
                    <li>Các suất trên ngừng bán vé ngay.</li>
                    <li>Đơn đã thanh toán được hoàn tiền tự động và khách nhận email báo hủy.</li>
                    <li>Đơn không hoàn được (ví dụ cổng thanh toán lỗi) sẽ được liệt kê để quầy xử lý tay.</li>
                    <li>Đơn vé không bị xóa, vẫn giữ lại lịch sử. Việc này không hoàn tác được.</li>
                </ul>
                <form method="POST" action="{{ route('admin.rooms.cancel-showtimes.store', $room) }}">
                    @csrf
                    <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                    <input type="hidden" name="to" value="{{ $to?->toDateString() }}">
                    <input type="hidden" name="expected_count" value="{{ $preview['showtime_count'] }}">
                    @if ($single)
                        <input type="hidden" name="showtime" value="{{ $single->id }}">
                    @endif
                    <div class="mb-3">
                        <label class="form-label" for="reason">Lý do hủy *</label>
                        <textarea id="reason" name="reason" class="form-control" rows="2" minlength="5" maxlength="500" required placeholder="Ví dụ: Máy chiếu phòng hỏng, đang chờ sửa">{{ old('reason') }}</textarea>
                        <div class="form-text">Lý do này được ghi vào email gửi khách.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="confirm_text">Gõ chữ <strong>HỦY</strong> để xác nhận *</label>
                        <input id="confirm_text" name="confirm_text" class="form-control" style="max-width: 200px" autocomplete="off" required>
                    </div>
                    <button class="btn btn-danger">{{ $single ? 'Hủy suất này và hoàn tiền' : 'Hủy '.$preview['showtime_count'].' suất chiếu' }}</button>
                </form>
            </div>
        </div>
    @endif
    @endunless
</div>
@endsection
