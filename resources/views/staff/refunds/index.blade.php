@extends('layouts.manage')

@section('title', 'Trả tiền cho khách - YUNFLIMS')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <span class="hero-kicker">TRẢ TIỀN CHO KHÁCH</span>
            <h1 class="h2 mt-2 mb-0">Các khoản rạp cần trả lại khách</h1>
        </div>
        <a href="{{ route('staff.refunds.index') }}" class="btn btn-outline-light">
            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Tải lại
        </a>
    </div>

    <div class="alert alert-info small">
        Danh sách gồm vé hoặc đồ ăn đã bị hủy sau khi khách trả tiền mặt hoặc chuyển khoản, và tiền khách chuyển dư hoặc chuyển muộn.
        Trả tiền cho khách xong mới bấm "Đã trả". Khoản <strong>tiền mặt</strong> cần bạn đang mở ca tại rạp đó, để khoản chi được ghi vào phiếu giao ca.
    </div>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <h2 class="h5 mt-4 mb-3">Chưa trả ({{ $waiting->count() }})</h2>
    @if ($waiting->isEmpty())
        <p class="text-secondary">Không có khoản nào cần trả.</p>
    @else
        <div class="table-responsive cinema-panel">
            <table class="table table-cards table-dark table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Đơn</th>
                        <th>Khách hàng</th>
                        <th class="text-end">Số tiền</th>
                        <th>Cách trả</th>
                        <th>Lý do</th>
                        <th>Từ lúc</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($waiting as $refund)
                        @php($customer = $refund->booking?->user ?? $refund->concessionOrder?->user)
                        <tr>
                            <td>
                                @if ($refund->booking)
                                    Vé {{ $refund->booking->booking_code }}<br>
                                    <span class="small text-secondary">{{ $refund->booking->showtime?->movie?->title }} · {{ $refund->cinema?->name }}</span>
                                @else
                                    Đồ ăn {{ $refund->concessionOrder?->order_code }}<br>
                                    <span class="small text-secondary">{{ $refund->cinema?->name }}</span>
                                @endif
                            </td>
                            <td>{{ $customer?->name ?? $refund->booking?->customer_name ?? $refund->concessionOrder?->customer_name ?? '—' }}<br>
                                <span class="small text-secondary">{{ $customer?->phone ?? $refund->booking?->customer_phone ?? $refund->concessionOrder?->customer_phone }}</span></td>
                            <td class="text-end fw-bold">{{ number_format((float) $refund->amount, 0, ',', '.') }} đ</td>
                            <td>
                                @if ($refund->method === \App\Models\PaymentRefund::METHOD_CASH)
                                    Trả tiền mặt tại quầy
                                @elseif ($refund->method === \App\Models\PaymentRefund::METHOD_BANK_TRANSFER)
                                    Rạp chuyển khoản trả khách
                                    @if ($refund->payment)<br><span class="small text-secondary">Khách đã chuyển với nội dung {{ \App\Services\Payment\BankTransferGateway::transferContent($refund->payment) }}</span>@endif
                                @else
                                    Hoàn qua trang quản lý của cổng thanh toán
                                @endif
                            </td>
                            <td class="small">{{ $refund->reason ?: '—' }}</td>
                            <td class="small">{{ $refund->requested_at?->format('H:i d/m/Y') }}</td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('staff.refunds.paid', $refund) }}"
                                      onsubmit="return confirm('Bạn đã trả {{ number_format((float) $refund->amount, 0, ',', '.') }} đ cho khách?')">
                                    @csrf
                                    @if ($refund->method !== \App\Models\PaymentRefund::METHOD_CASH)
                                        <input name="note" class="form-control form-control-sm mb-1" maxlength="500" required style="min-width: 220px"
                                               placeholder="Đã chuyển vào STK nào, mã giao dịch" aria-label="Ghi chú chuyển trả">
                                    @endif
                                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Đã trả</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 class="h5 mt-5 mb-3">Đã trả (7 ngày gần đây)</h2>
    @if ($done->isEmpty())
        <p class="text-secondary">Chưa có.</p>
    @else
        <div class="table-responsive cinema-panel">
            <table class="table table-dark align-middle mb-0 small">
                <thead><tr><th>Đơn</th><th class="text-end">Số tiền</th><th>Cách trả</th><th>Người trả</th><th>Lúc</th></tr></thead>
                <tbody>
                    @foreach ($done as $refund)
                        <tr>
                            <td>{{ $refund->booking?->booking_code ?? $refund->concessionOrder?->order_code }}</td>
                            <td class="text-end">{{ number_format((float) $refund->amount, 0, ',', '.') }} đ</td>
                            <td>{{ $refund->method === \App\Models\PaymentRefund::METHOD_CASH ? 'Tiền mặt' : 'Chuyển khoản' }}</td>
                            <td>{{ $refund->processor?->name ?? '—' }}</td>
                            <td>{{ $refund->processed_at?->format('H:i d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
