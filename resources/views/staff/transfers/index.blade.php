@extends('layouts.manage')

@section('title', 'Xác nhận chuyển khoản - YUNFLIMS')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <span class="hero-kicker">CHUYỂN KHOẢN NGÂN HÀNG</span>
            <h1 class="h2 mt-2 mb-0">Xác nhận khách đã chuyển khoản</h1>
        </div>
        <a href="{{ route('staff.transfers.index', request()->query()) }}" class="btn btn-outline-light">
            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Tải lại
        </a>
    </div>

    <div class="alert alert-info small">
        Mở ứng dụng ngân hàng của rạp, tìm khoản tiền vào có <strong>nội dung</strong> trùng với cột "Nội dung chuyển khoản" bên dưới
        và <strong>đúng số tiền</strong>, rồi mới bấm "Đã nhận tiền". Không xác nhận khi chưa thấy tiền vào tài khoản.
    </div>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="GET" class="cinema-panel p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-md-6 col-lg-4">
                <label class="form-label" for="transfer-search">Nội dung chuyển khoản hoặc mã đơn</label>
                <input id="transfer-search" type="search" name="search" value="{{ $search }}" class="form-control">
            </div>
            <div class="col-auto">
                <button class="btn btn-warning" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Tìm</button>
            </div>
        </div>
    </form>

    @php
        $rows = [
            ['title' => 'Đang chờ tiền về', 'items' => $waiting, 'empty' => 'Không có khách nào đang chờ xác nhận chuyển khoản.', 'late' => false],
            ['title' => 'Đã quá hạn hoặc khách đổi cách trả (2 ngày gần đây)', 'items' => $expired, 'empty' => 'Không có.', 'late' => true],
        ];
    @endphp

    @foreach ($rows as $row)
        <h2 class="h5 mt-4 mb-3">{{ $row['title'] }}</h2>
        @if ($row['late'])
            <p class="small text-secondary">Chỉ xác nhận ở đây khi khách báo đã chuyển tiền muộn. Hệ thống sẽ ghi nhận tiền nhưng ghế hoặc món có thể đã trả lại, hoặc đơn đã được trả bằng cách khác; khi đó khoản tiền tự vào mục <a href="{{ route('staff.refunds.index') }}">Trả tiền cho khách</a>.</p>
        @endif
        @if ($row['items']->isEmpty())
            <p class="text-secondary">{{ $row['empty'] }}</p>
        @else
            <div class="table-responsive cinema-panel">
                <table class="table table-cards table-dark table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nội dung chuyển khoản</th>
                            <th class="text-end">Số tiền</th>
                            <th>Đơn</th>
                            <th>Khách hàng</th>
                            <th>Tạo lúc</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($row['items'] as $payment)
                            @php($content = \App\Services\Payment\BankTransferGateway::transferContent($payment))
                            @php($customer = $payment->booking?->user ?? $payment->concessionOrder?->user)
                            <tr>
                                <td><strong class="text-warning">{{ $content }}</strong></td>
                                <td class="text-end fw-bold">{{ number_format((float) $payment->amount, 0, ',', '.') }} đ</td>
                                <td>
                                    @if ($payment->booking)
                                        Vé {{ $payment->booking->booking_code }}<br>
                                        <span class="small text-secondary">{{ $payment->booking->showtime?->movie?->title }} · {{ $payment->booking->showtime?->room?->cinema?->name }}</span>
                                        @if ($row['late'] && $payment->booking->payment_status === 'paid')
                                            <br><span class="badge bg-success-subtle text-success-emphasis" data-paid-another-way>Đơn đã trả xong bằng cách khác</span>
                                        @elseif ($row['late'] && $payment->booking->status === 'cancelled')
                                            <br><span class="badge bg-secondary">Đơn đã hủy</span>
                                        @endif
                                    @else
                                        Đồ ăn {{ $payment->concessionOrder?->order_code }}<br>
                                        <span class="small text-secondary">{{ $payment->concessionOrder?->cinema?->name }}</span>
                                        @if ($row['late'] && $payment->concessionOrder?->paid_at)
                                            <br><span class="badge bg-success-subtle text-success-emphasis" data-paid-another-way>Đơn đã trả xong bằng cách khác</span>
                                        @endif
                                    @endif
                                </td>
                                <td>{{ $customer?->name ?? $payment->booking?->customer_name ?? '—' }}<br><span class="small text-secondary">{{ $customer?->phone }}</span></td>
                                <td>{{ $payment->created_at?->format('H:i d/m/Y') }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('staff.transfers.confirm', $payment) }}"
                                          onsubmit="return confirm('Bạn đã thấy {{ number_format((float) $payment->amount, 0, ',', '.') }} đ với nội dung {{ $content }} trong tài khoản ngân hàng của rạp?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $row['late'] ? 'btn-outline-warning' : 'btn-success' }}">
                                            <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Đã nhận tiền
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach
</div>
@endsection
