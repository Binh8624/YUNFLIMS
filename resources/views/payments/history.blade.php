@extends('layouts.app')

@section('title', 'Lịch sử giao dịch - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <span class="hero-kicker">TÀI KHOẢN CỦA BẠN</span>
            <h1 class="section-title mt-2 mb-0">Lịch sử giao dịch</h1>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('bookings.history') }}" class="btn btn-outline-light">Vé của tôi</a>
            <a href="{{ route('concession-orders.index') }}" class="btn btn-outline-light">Đơn đồ ăn</a>
        </div>
    </div>

    @php
        $statusLabels = ['pending' => 'Đang chờ cổng xác nhận', 'succeeded' => 'Thành công', 'failed' => 'Thất bại / đã hủy', 'timeout' => 'Hết thời gian', 'refunded' => 'Đã hoàn tiền'];
        $statusClasses = ['pending' => 'bg-warning text-dark', 'succeeded' => 'bg-success', 'failed' => 'bg-danger', 'timeout' => 'bg-secondary', 'refunded' => 'bg-info text-dark'];
    @endphp

    @if ($payments->isEmpty())
        <div class="alert alert-secondary border-0">Bạn chưa có giao dịch thanh toán online nào.</div>
    @else
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Mã giao dịch</th>
                        <th>Đơn</th>
                        <th>Cách trả</th>
                        <th class="text-end">Số tiền</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td>{{ $payment->created_at->format('d/m/Y H:i') }}</td>
                            <td>
                                @if ($payment->gateway === \App\Services\Payment\BankTransferGateway::NAME)
                                    {{-- Chuyển khoản: hiện đúng nội dung chuyển khoản khách đã ghi, không hiện mã nội bộ của rạp. --}}
                                    <div>{{ \App\Services\Payment\BankTransferGateway::transferContent($payment) }}</div>
                                    <div class="small text-secondary">Nội dung chuyển khoản</div>
                                @else
                                    <div>{{ $payment->order_ref }}</div>
                                    @if ($payment->transaction_code)
                                        <div class="small text-secondary">Mã giao dịch bên {{ config("payment.gateways.{$payment->gateway}.label", 'cổng thanh toán') }}: {{ $payment->transaction_code }}</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if ($payment->booking)
                                    <a href="{{ route('bookings.show', $payment->booking) }}">Vé {{ $payment->booking->booking_code }}</a>
                                    <div class="small text-secondary">{{ $payment->booking->showtime?->movie?->title }}</div>
                                @elseif ($payment->concessionOrder)
                                    <a href="{{ route('concession-orders.show', $payment->concessionOrder) }}">Đồ ăn {{ $payment->concessionOrder->order_code }}</a>
                                @endif
                            </td>
                            <td>{{ \App\Support\Labels::paymentMethod($payment->method ?: $payment->gateway) }}</td>
                            <td class="text-end">{{ number_format((float) $payment->amount, 0, ',', '.') }} đ</td>
                            <td>
                                <span class="badge {{ $statusClasses[$payment->status] ?? 'bg-secondary' }}">{{ $statusLabels[$payment->status] ?? $payment->status }}</span>
                                @foreach ($payment->refunds as $refund)
                                    <div class="small text-secondary">Hoàn {{ number_format((float) $refund->amount, 0, ',', '.') }} đ · {{ \App\Support\Labels::transactionStatus($refund->status) }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    @endif
</div>
@endsection
