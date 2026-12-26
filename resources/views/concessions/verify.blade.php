@extends('layouts.app')

@section('title', 'Xác minh đơn đồ ăn - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="card bg-dark text-white border-secondary mx-auto cinema-panel ys-page-medium">
        <div class="card-body p-4">
            <span class="hero-kicker">XÁC MINH ĐƠN ĐỒ ĂN</span>
            <h1 class="h3 mt-2 text-break">{{ $order->order_code }}</h1>
            <p>
                <span class="badge {{ $order->status === 'paid' ? 'bg-success' : ($order->status === 'cancelled' ? 'bg-danger' : 'bg-warning text-dark') }}">
                    {{ ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy'][$order->status] }}
                </span>
                <span class="badge bg-secondary">{{ ['pending' => 'Chờ chuẩn bị', 'preparing' => 'Đang chuẩn bị', 'ready' => 'Sẵn sàng nhận', 'completed' => 'Đã nhận', 'cancelled' => 'Đã hủy'][$order->fulfillment_status] }}</span>
            </p>
            @foreach ($order->items as $item)
                <div class="d-flex justify-content-between border-bottom border-secondary py-2">
                    <span>{{ $item->product_name }} × {{ $item->quantity }}</span>
                    <span>{{ number_format((float) $item->line_total, 0, ',', '.') }} đ</span>
                </div>
            @endforeach
            <p class="text-end fw-bold text-warning mt-3 mb-0">Tổng tiền: {{ number_format((float) $order->total_amount, 0, ',', '.') }} đ</p>
        </div>
    </div>
</div>
@endsection
