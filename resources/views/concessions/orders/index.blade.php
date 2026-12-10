@extends('layouts.app')

@section('title', 'Đơn đồ ăn của tôi - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <span class="hero-kicker">TÀI KHOẢN CỦA BẠN</span>
            <h1 class="section-title mt-2 mb-0">Đơn đồ ăn của tôi</h1>
        </div>
        <a href="{{ route('concessions.index') }}" class="btn btn-red"><i class="bi bi-cup-straw me-2"></i>Đặt đồ ăn</a>
    </div>

    @if ($orders->isEmpty())
        <div class="alert alert-secondary border-0">Bạn chưa có đơn đồ ăn nào.</div>
    @else
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle">
                <thead><tr><th>Mã đơn</th><th>Ngày tạo</th><th>Sản phẩm</th><th class="text-end">Tổng</th><th>Thanh toán</th><th>Nhận hàng</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><a href="{{ route('concession-orders.show', $order) }}">{{ $order->order_code }}</a>
                                @if ($order->booking)<div class="small text-secondary">Kèm vé {{ $order->booking->booking_code }}</div>@endif
                            </td>
                            <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                            <td class="small">{{ $order->items->map(fn ($item) => $item->product_name.' × '.$item->quantity)->implode(', ') }}</td>
                            <td class="text-end">{{ number_format((float) $order->total_amount, 0, ',', '.') }} đ</td>
                            <td>{{ ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy'][$order->status] ?? $order->status }}</td>
                            <td>{{ ['pending' => 'Chờ chuẩn bị', 'preparing' => 'Đang chuẩn bị', 'ready' => 'Sẵn sàng nhận', 'completed' => 'Đã nhận', 'cancelled' => 'Đã hủy'][$order->fulfillment_status] ?? $order->fulfillment_status }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    @endif
</div>
@endsection
