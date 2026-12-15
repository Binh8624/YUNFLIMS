@extends('layouts.staff')

@section('title', 'Báo cáo ca - YUNFLIMS')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">BÁO CÁO VẬN HÀNH</span>
            <h1 class="h2 mt-2 mb-0">Báo cáo ca làm việc</h1>
        </div>
        <a href="{{ route('staff.dashboard') }}" class="btn btn-outline-light">Khu vực nhân viên</a>
    </div>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="GET" class="cinema-panel p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="report-from" class="form-label">Bắt đầu ca</label>
                <input id="report-from" type="datetime-local" name="from" class="form-control" value="{{ $from->format('Y-m-d\TH:i') }}" required>
            </div>
            <div class="col-md-4">
                <label for="report-to" class="form-label">Kết thúc ca</label>
                <input id="report-to" type="datetime-local" name="to" class="form-control" value="{{ $to->format('Y-m-d\TH:i') }}" required>
            </div>
            <div class="col-md-3">
                <label for="report-cinema" class="form-label">Rạp</label>
                <select id="report-cinema" name="cinema_id" class="form-select">
                    <option value="">Tất cả rạp được phân công</option>
                    @foreach ($cinemas as $cinema)
                        <option value="{{ $cinema->id }}" @selected((string) $cinemaId === (string) $cinema->id)>{{ $cinema->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1"><button class="btn btn-danger w-100" type="submit">Lọc</button></div>
        </div>
        @php($day = $from->copy()->startOfDay())
        <div class="d-flex flex-wrap gap-2 mt-2">
            <span class="small text-secondary align-self-center">Chọn nhanh ca ngày {{ $day->format('d/m') }}:</span>
            @foreach (['Ca sáng' => [8, 14], 'Ca chiều' => [14, 19], 'Ca tối' => [19, 24], 'Cả ngày' => [0, 24]] as $shiftLabel => [$startHour, $endHour])
                <a class="btn btn-sm btn-outline-light" href="{{ route('staff.reports', array_filter([
                    'from' => $day->copy()->addHours($startHour)->format('Y-m-d\TH:i'),
                    'to' => $day->copy()->addHours($endHour)->subMinute()->format('Y-m-d\TH:i'),
                    'cinema_id' => $cinemaId,
                ])) }}">{{ $shiftLabel }}</a>
            @endforeach
        </div>
        <p class="small text-secondary mt-2 mb-0">@cannot('manage-reports')Báo cáo chỉ gồm giao dịch do bạn thực hiện. @endcannot Khoảng báo cáo tối đa 24 giờ. Vé và đồ ăn được tổng hợp riêng; đồ ăn kèm đơn vé không cộng vào doanh thu vé.</p>
    </form>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Số vé bán', number_format($ticketCount, 0, ',', '.'), 'bi-ticket-perforated'],
            ['Doanh thu vé', number_format($ticketRevenue, 0, ',', '.').' đ', 'bi-cash-stack'],
            ['Doanh thu đồ ăn', number_format($foodRevenue, 0, ',', '.').' đ', 'bi-cup-straw'],
            ['Giảm giá voucher', '-'.number_format($discountTotal, 0, ',', '.').' đ', 'bi-percent'],
            ['Thực thu', number_format($ticketRevenue + $foodRevenue - $discountTotal, 0, ',', '.').' đ', 'bi-graph-up-arrow'],
            ['Đơn vé đã hủy', number_format($cancelledBookings, 0, ',', '.'), 'bi-x-circle'],
            ['Đơn đồ ăn hủy', number_format($cancelledFoodOrders, 0, ',', '.'), 'bi-bag-x'],
        ] as [$label, $value, $icon])
            <div class="col-6 col-lg-4 col-xxl">
                <div class="cinema-panel p-3 h-100">
                    <i class="bi {{ $icon }} text-danger fs-4" aria-hidden="true"></i>
                    <span class="d-block small text-secondary mt-2">{{ $label }}</span>
                    <strong class="d-block fs-5">{{ $value }}</strong>
                </div>
            </div>
        @endforeach
    </div>

    <section class="cinema-panel p-3 mb-4">
        <h2 class="h5">Doanh thu đồ ăn theo sản phẩm</h2>
        <div class="table-responsive">
            <table class="table table-dark table-sm align-middle mb-0">
                <thead><tr><th>Sản phẩm</th><th class="text-end">Số lượng</th><th class="text-end">Doanh thu</th><th class="text-end">Tỷ trọng</th></tr></thead>
                <tbody>
                    @forelse ($foodByProduct as $row)
                        <tr>
                            <td>{{ $row->product_name }}</td>
                            <td class="text-end">{{ number_format((int) $row->quantity, 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format((float) $row->revenue, 0, ',', '.') }} đ</td>
                            <td class="text-end">{{ $foodRevenue > 0 ? number_format((float) $row->revenue * 100 / $foodRevenue, 1, ',', '.') : 0 }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary">Chưa bán đồ ăn trong khoảng này.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-xl-6">
            <section class="cinema-panel p-3 h-100">
                <h2 class="h5">Đơn vé đã thu</h2>
                <div class="table-responsive">
                    <table class="table table-dark table-sm align-middle">
                        <thead><tr><th>Mã</th><th>Khách / phim</th><th>Thu lúc</th><th class="text-end">Tiền vé</th></tr></thead>
                        <tbody>
                            @forelse ($sales as $booking)
                                <tr>
                                    <td><a href="{{ route('staff.bookings.show', $booking) }}">{{ $booking->booking_code }}</a></td>
                                    <td>{{ $booking->customer_name ?? $booking->user?->name ?? 'Khách tại quầy' }}<div class="small text-secondary">{{ $booking->showtime->movie->title }}</div></td>
                                    <td>{{ $booking->paid_at?->format('H:i') }}</td>
                                    <td class="text-end">{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary">Chưa có vé bán trong ca.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="cinema-panel p-3 h-100">
                <h2 class="h5">Đơn đồ ăn đã thu</h2>
                <div class="table-responsive">
                    <table class="table table-dark table-sm align-middle">
                        <thead><tr><th>Mã</th><th>Rạp / sản phẩm</th><th>Thu lúc</th><th class="text-end">Tiền đồ ăn</th></tr></thead>
                        <tbody>
                            @forelse ($foodSales as $order)
                                <tr>
                                    <td><a href="{{ route('staff.concessions.show', $order) }}">{{ $order->order_code }}</a></td>
                                    <td>{{ $order->cinema?->name ?? 'Đơn kèm vé' }}<div class="small text-secondary">{{ $order->items->map(fn ($item) => $item->product_name.' × '.$item->quantity)->join(', ') }}</div></td>
                                    <td>{{ $order->paid_at?->format('H:i') }}</td>
                                    <td class="text-end">{{ number_format((float) $order->total_amount, 0, ',', '.') }} đ</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary">Chưa có đơn đồ ăn trong ca.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="cinema-panel p-3 h-100">
                <h2 class="h5">Vé đã soát</h2>
                <div class="table-responsive">
                    <table class="table table-dark table-sm align-middle">
                        <thead><tr><th>Mã vé</th><th>Phim / ghế</th><th>Soát bởi</th><th>Thời gian</th></tr></thead>
                        <tbody>
                            @forelse ($checkedTickets as $ticket)
                                <tr>
                                    <td>{{ $ticket->ticket_code }}</td>
                                    <td>{{ $ticket->booking->showtime->movie->title }}<div class="small text-secondary">{{ $ticket->seat->seat_code ?: $ticket->seat->row_number.$ticket->seat->seat_number }} · {{ $ticket->booking->showtime->starts_at->format('d/m H:i') }}</div></td>
                                    <td>{{ $ticket->checker?->name ?? '—' }}</td>
                                    <td>{{ $ticket->ticket_used_at?->format('H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary">Chưa soát vé trong ca.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="cinema-panel p-3 h-100">
                <h2 class="h5">Đơn đồ ăn đã giao</h2>
                <div class="table-responsive">
                    <table class="table table-dark table-sm align-middle">
                        <thead><tr><th>Mã đơn</th><th>Sản phẩm</th><th>Giao bởi</th><th>Thời gian</th></tr></thead>
                        <tbody>
                            @forelse ($handedFoodOrders as $order)
                                <tr>
                                    <td>{{ $order->order_code }}</td>
                                    <td>{{ $order->items->map(fn ($item) => $item->product_name.' × '.$item->quantity)->join(', ') }}</td>
                                    <td>{{ $order->fulfilledBy?->name ?? '—' }}</td>
                                    <td>{{ $order->fulfilled_at?->format('H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary">Chưa giao đồ ăn trong ca.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
