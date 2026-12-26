@extends('layouts.manage')

@section('title', 'Chi tiết đơn đồ ăn - YUNFLIMS')

@section('content')
<div class="container py-4">
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    @php
        $paymentLabels = ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy'];
        $fulfillmentLabels = ['pending' => 'Chờ chuẩn bị', 'preparing' => 'Đang chuẩn bị', 'ready' => 'Sẵn sàng nhận', 'completed' => 'Đã nhận hàng', 'cancelled' => 'Đã hủy'];
        $cinemaName = $order->cinema?->name ?? $order->booking?->showtime?->room?->cinema?->name ?? '—';
    @endphp

    <article class="card bg-dark text-white border-secondary mx-auto ys-page-xwide" id="food-receipt">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <span class="hero-kicker">ĐƠN NHẬN ĐỒ ĂN</span>
                    <h1 class="h3 mt-2 text-break">{{ $order->order_code }}</h1>
                    <p class="text-secondary">{{ $cinemaName }} · {{ $order->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <div class="text-end">
                    <span class="badge {{ $order->status === 'paid' ? 'bg-success' : ($order->status === 'cancelled' ? 'bg-danger' : 'bg-warning text-dark') }}">{{ $paymentLabels[$order->status] ?? $order->status }}</span>
                    <div class="mt-2">{{ $fulfillmentLabels[$order->fulfillment_status] ?? $order->fulfillment_status }}</div>
                </div>
            </div>

            <dl class="row mt-3">
                <dt class="col-sm-3">Khách hàng</dt><dd class="col-sm-9">{{ $order->customer_name ?? $order->booking?->customer_name ?? $order->user?->name ?? 'Bán tại quầy' }}</dd>
                <dt class="col-sm-3">Điện thoại</dt><dd class="col-sm-9">{{ $order->customer_phone ?? $order->booking?->customer_phone ?? '—' }}</dd>
                <dt class="col-sm-3">Đơn vé</dt><dd class="col-sm-9">{{ $order->booking?->booking_code ?? 'Đơn đồ ăn riêng' }}</dd>
                <dt class="col-sm-3">Tạo bởi</dt><dd class="col-sm-9">{{ $order->creator?->name ?? 'Khách trực tuyến' }}</dd>
                <dt class="col-sm-3">Thu tiền bởi</dt><dd class="col-sm-9">{{ $order->paidBy?->name ?? 'Trả cùng đơn vé / chưa thu tiền' }}</dd>
                <dt class="col-sm-3">Chuẩn bị bởi</dt><dd class="col-sm-9">{{ $order->preparedBy?->name ?? '—' }} @if($order->prepared_at) · {{ $order->prepared_at->format('d/m/Y H:i') }} @endif</dd>
                <dt class="col-sm-3">Sẵn sàng bởi</dt><dd class="col-sm-9">{{ $order->readyBy?->name ?? '—' }} @if($order->ready_at) · {{ $order->ready_at->format('d/m/Y H:i') }} @endif</dd>
                <dt class="col-sm-3">Giao hàng bởi</dt><dd class="col-sm-9">{{ $order->fulfilledBy?->name ?? '—' }} @if($order->fulfilled_at) · {{ $order->fulfilled_at->format('d/m/Y H:i') }} @endif</dd>
            </dl>

            <div class="table-responsive">
                <table class="table table-dark align-middle">
                    <thead><tr><th>Sản phẩm</th><th class="text-center">Số lượng</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
                    <tbody>
                        @foreach ($order->items as $item)
                            <tr>
                                <td>{{ $item->product_name }}</td>
                                <td class="text-center">{{ $item->quantity }}</td>
                                <td class="text-end">{{ number_format((float) $item->unit_price, 0, ',', '.') }} đ</td>
                                <td class="text-end">{{ number_format((float) $item->line_total, 0, ',', '.') }} đ</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <h2 class="h4 text-warning text-end">Tổng đồ ăn: {{ number_format((float) $order->total_amount, 0, ',', '.') }} đ</h2>

            <div class="row g-4 align-items-center mt-2">
                <div class="col-md-6">
                    @if ($order->status === 'pending' && ! $order->booking_id)
                        <form method="POST" action="{{ route('staff.concessions.payment', $order) }}" class="mb-2" onsubmit="return confirm('Xác nhận đã thu tiền mặt?')">
                            @csrf
                            <button class="btn btn-success w-100" type="submit">Xác nhận đã thu tiền mặt</button>
                        </form>
                    @endif
                    @if ($order->status === 'paid' && $order->fulfillment_status === 'pending')
                        <form method="POST" action="{{ route('staff.concessions.prepare', $order) }}" class="mb-2">
                            @csrf
                            <button class="btn btn-outline-warning w-100" type="submit">Bắt đầu chuẩn bị</button>
                        </form>
                    @endif
                    @if ($order->status === 'paid' && $order->fulfillment_status === 'preparing')
                        <form method="POST" action="{{ route('staff.concessions.ready', $order) }}" class="mb-2">
                            @csrf
                            <button class="btn btn-outline-success w-100" type="submit">Đánh dấu sẵn sàng nhận</button>
                        </form>
                    @endif
                    @if ($order->status === 'pending')
                        <form method="POST" action="{{ route('staff.concessions.cancel', $order) }}" onsubmit="return confirm('Hủy đơn chưa thanh toán?')">
                            @csrf
                            <label class="form-label" for="cancel-reason">Lý do hủy</label>
                            <input id="cancel-reason" name="reason" class="form-control mb-2" maxlength="500" required>
                            <button class="btn btn-outline-danger w-100" type="submit">Hủy đơn chưa thanh toán</button>
                        </form>
                    @endif
                    @if ($order->status === 'paid' && $order->booking_id === null && $order->fulfillment_status !== 'completed' && auth()->user()->hasPermission('manage_reports'))
                        <form method="POST" action="{{ route('staff.concessions.refund', $order) }}" class="mt-3" onsubmit="return confirm('Hủy đơn đã thu tiền và trả lại tiền cho khách?')">
                            @csrf
                            <label class="form-label" for="refund-reason">Lý do hoàn đơn (bán nhầm, khách đổi ý...)</label>
                            <input id="refund-reason" name="reason" class="form-control mb-2" maxlength="500" required>
                            <button class="btn btn-outline-danger w-100" type="submit">Hủy đơn và trả lại tiền</button>
                        </form>
                    @endif
                </div>
                <div class="col-md-6 text-center">
                    @if ($order->qrSvg())
                        <div class="bg-white p-2 rounded d-inline-block">{!! $order->qrSvg() !!}</div>
                        <p class="small text-secondary mt-2 mb-0">QR nhận hàng · Chỉ hợp lệ khi đã thanh toán và sẵn sàng nhận</p>
                    @endif
                </div>
            </div>
        </div>
    </article>
    <div class="d-flex justify-content-center gap-2 mt-3 no-print">
        <a href="{{ route('staff.concessions.index', request()->query()) }}" class="btn btn-outline-light">Quay lại danh sách</a>
        <button class="btn btn-danger" type="button" onclick="window.print()">In phiếu</button>
    </div>
</div>
<style>
    @media print {
        body { background: #fff !important; color: #000 !important; }
        body * { visibility: hidden; }
        #food-receipt, #food-receipt * { visibility: visible; }
        #food-receipt { position: absolute; inset: 0; width: 100%; max-width: none !important; color: #000 !important; background: #fff !important; border: 0 !important; }
        .no-print, #food-receipt form { display: none !important; }
        #food-receipt .text-secondary { color: #444 !important; }
    }
</style>
@endsection
