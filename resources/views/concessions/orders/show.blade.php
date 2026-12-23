@extends('layouts.app')

@section('title', 'Đơn đồ ăn - YUNFLIMS')

@section('content')
<div class="container py-5">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="card bg-dark text-white border-secondary mx-auto cinema-panel ys-page-wide">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <span class="hero-kicker">Đơn đồ ăn</span>
                    <h1 class="h3 mt-2">{{ $order->order_code }}</h1>
                    <p class="text-secondary">Tạo lúc {{ $order->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <div class="text-end">
                    <span class="badge {{ $order->status === 'paid' ? 'bg-success' : ($order->status === 'cancelled' ? 'bg-danger' : 'bg-warning text-dark') }}">
                        {{ ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy'][$order->status] }}
                    </span>
                    @if ($order->status !== 'cancelled')
                        <div class="small text-secondary mt-2">
                            {{ ['pending' => 'Chờ chuẩn bị', 'preparing' => 'Đang chuẩn bị', 'ready' => 'Sẵn sàng nhận', 'completed' => 'Đã nhận hàng', 'cancelled' => 'Đã hủy'][$order->fulfillment_status] }}
                        </div>
                    @endif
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
                    @if ($order->booking_id)
                        <p class="small text-secondary text-end mb-0">Đơn này được thanh toán cùng đơn vé {{ $order->booking?->booking_code }}.</p>
                    @elseif ($order->status === 'pending')
                        @if ($paymentGateways !== [])
                            <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
                                @foreach ($paymentGateways as $gateway)
                                    @foreach ($gateway['methods'] as $methodKey => $methodLabel)
                                        <form method="POST" action="{{ route('concession-orders.pay', $order) }}">
                                            @csrf
                                            <input type="hidden" name="gateway" value="{{ $gateway['name'] }}">
                                            <input type="hidden" name="method" value="{{ $methodKey }}">
                                            <button type="submit" class="btn btn-outline-warning btn-sm">
                                                <i class="bi {{ $gateway['name'] === 'vietqr' ? 'bi-qr-code' : (str_starts_with($methodKey, 'momo') ? 'bi-wallet2' : 'bi-credit-card') }} me-1" aria-hidden="true"></i>{{ $methodLabel }}
                                            </button>
                                        </form>
                                    @endforeach
                                @endforeach
                            </div>
                            <p class="small text-secondary text-end mt-2 mb-0">Hoặc thanh toán tại quầy khi nhận hàng.</p>
                        @else
                            <p class="small text-secondary text-end mb-0">Đơn này thanh toán và nhận hàng tại quầy.</p>
                        @endif
                    @endif
                    @if ($order->payments->isNotEmpty())
                        <p class="small text-secondary text-end mt-2 mb-0">
                            Giao dịch gần nhất: {{ $order->payments->first()->order_ref }} · {{ \App\Support\Labels::transactionStatus($order->payments->first()->status) }}
                            · <a href="{{ route('payments.history') }}">Xem lịch sử giao dịch</a>
                        </p>
                    @endif
                </div>
                <div class="col-md-4 text-center">
                    @if ($order->status === 'cancelled')
                        <p class="text-secondary mb-0">Đơn đã hủy, không dùng để nhận món được nữa.</p>
                    @else
                        <div class="d-inline-block bg-white p-2 rounded">{!! $order->qrSvg() !!}</div>
                        <p class="small text-secondary mt-2 mb-0">Xuất trình mã QR tại quầy bắp nước</p>
                    @endif
                </div>
            </div>

            @if ($order->status === 'pending' && $order->booking_id === null)
                <form method="POST" action="{{ route('concession-orders.cancel', $order) }}" class="d-inline"
                      onsubmit="return confirm('Hủy đơn đồ ăn {{ $order->order_code }}? Nếu bạn đã chuyển khoản cho đơn này, đừng hủy mà hãy liên hệ quầy bắp nước.')">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger mt-3 me-2">
                        <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Hủy đơn
                    </button>
                </form>
            @endif
            <a href="{{ route('concessions.index') }}" class="btn btn-outline-light mt-3">Quay lại sản phẩm</a>
            <a href="{{ route('concession-orders.index') }}" class="btn btn-outline-light mt-3 ms-2">Đơn đồ ăn của tôi</a>
        </div>
    </div>
</div>
@endsection
