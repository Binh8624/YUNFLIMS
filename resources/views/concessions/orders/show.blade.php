@extends('layouts.app')

@section('title', 'Đơn đồ ăn - YUNFLIMS')

@section('content')
<div class="container py-5">
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="card bg-dark text-white border-secondary mx-auto cinema-panel" style="max-width:900px">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <span class="hero-kicker">ĐƠN ĐỒ ĂN</span>
                    <h1 class="h3 mt-2">{{ $order->order_code }}</h1>
                    <p class="text-secondary">Tạo lúc {{ $order->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <div class="text-end">
                    <span class="badge {{ $order->status === 'paid' ? 'bg-success' : ($order->status === 'cancelled' ? 'bg-danger' : 'bg-warning text-dark') }}">
                        {{ ['pending' => 'Chờ thanh toán tại quầy', 'paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy'][$order->status] }}
                    </span>
                    <div class="small text-secondary mt-2">
                        {{ ['pending' => 'Chờ chuẩn bị', 'preparing' => 'Đang chuẩn bị', 'ready' => 'Sẵn sàng nhận', 'completed' => 'Đã nhận hàng', 'cancelled' => 'Đã hủy'][$order->fulfillment_status] }}
                    </div>
                </div>
            </div>

            <div class="row g-4 align-items-center mt-2">
                <div class="col-md-8">
                    <div class="table-responsive">
                        <table class="table table-dark align-middle">
                            <thead><tr><th>Sản phẩm</th><th class="text-center">SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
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
                    <p class="small text-secondary text-end mb-0">Đơn này thanh toán và nhận hàng tại quầy.</p>
                </div>
                <div class="col-md-4 text-center">
                    <div class="d-inline-block bg-white p-2 rounded">{!! $order->qrSvg() !!}</div>
                    <p class="small text-secondary mt-2 mb-0">Xuất trình mã QR tại quầy bắp nước</p>
                </div>
            </div>

            <a href="{{ route('concessions.index') }}" class="btn btn-outline-light mt-3">Quay lại sản phẩm</a>
        </div>
    </div>
</div>
@endsection
