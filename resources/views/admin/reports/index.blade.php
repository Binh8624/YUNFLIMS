@extends('layouts.manage')

@section('title', 'Báo cáo kinh doanh - Quản trị YUNFLIMS')

@section('content')
@php($vnd = fn ($v) => number_format((float) $v, 0, ',', '.').' đ')
@php($query = array_filter(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'cinema_id' => $cinemaId, 'group' => $group]))
<div class="container-fluid admin-dashboard">
    <div class="admin-page-header">
        <div>
            <span class="admin-page-eyebrow">PHÂN TÍCH KINH DOANH</span>
            <h1>Báo cáo kinh doanh</h1>
            <p>Số liệu thật từ đơn đã thanh toán trong các rạp bạn được phân công. Thực thu = tiền vé + đồ ăn − giảm giá.</p>
        </div>
        <a href="{{ route('admin.reports.export', $query) }}" class="btn btn-outline-light">
            <i class="bi bi-download me-1" aria-hidden="true"></i> Tải file Excel
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <form method="GET" action="{{ route('admin.reports.index') }}" class="admin-dashboard-filters">
        <div>
            <label for="report-from" class="form-label">Từ ngày</label>
            <input id="report-from" type="date" name="from" class="form-control" value="{{ $from->format('Y-m-d') }}" required>
        </div>
        <div>
            <label for="report-to" class="form-label">Đến ngày</label>
            <input id="report-to" type="date" name="to" class="form-control" value="{{ $to->format('Y-m-d') }}" required>
        </div>
        <div>
            <label for="report-group" class="form-label">Nhóm theo</label>
            <select id="report-group" name="group" class="form-select">
                @foreach ($groups as $key => $label)
                    <option value="{{ $key }}" @selected($group === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="report-cinema" class="form-label">Cụm rạp</label>
            <select id="report-cinema" name="cinema_id" class="form-select">
                <option value="">Tất cả rạp được phân công</option>
                @foreach ($cinemas as $cinema)
                    <option value="{{ $cinema->id }}" @selected((string) $cinemaId === (string) $cinema->id)>{{ $cinema->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-outline-light"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Lọc</button>
    </form>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach ([
            'Hôm nay' => [now(), now(), 'day'],
            '7 ngày' => [now()->subDays(6), now(), 'day'],
            'Tháng này' => [now()->startOfMonth(), now(), 'day'],
            '12 tuần' => [now()->subWeeks(11)->startOfWeek(), now(), 'week'],
            '12 tháng' => [now()->subMonths(11)->startOfMonth(), now(), 'month'],
        ] as $label => [$qFrom, $qTo, $qGroup])
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.reports.index', array_filter(['from' => $qFrom->format('Y-m-d'), 'to' => $qTo->format('Y-m-d'), 'group' => $qGroup, 'cinema_id' => $cinemaId])) }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        @foreach ([
            ['Thực thu', $vnd($summary['net_revenue']), 'bi-cash-stack', $from->format('d/m/Y').' – '.$to->format('d/m/Y').(($summary['proof_extra'] ?? 0) > 0 ? ' · gồm '.$vnd($summary['proof_extra']).' thu thêm do sai vé ưu đãi' : '')],
            ['Tiền vé', $vnd($summary['ticket_revenue']), 'bi-ticket-perforated', number_format($summary['tickets'], 0, ',', '.').' vé · '.number_format($summary['bookings'], 0, ',', '.').' đơn'],
            ['Tiền đồ ăn', $vnd($summary['food_revenue']), 'bi-cup-straw', number_format($summary['food_orders'], 0, ',', '.').' đơn đồ ăn'],
            ['Giảm giá voucher', ((float) $summary['discount'] > 0 ? '-' : '').$vnd($summary['discount']), 'bi-percent', 'Mỗi đơn vé trung bình '.$vnd($summary['average_order']).' (sau giảm giá)'],
        ] as [$label, $value, $icon, $note])
            <div class="col-6 col-xl-3">
                <article class="admin-stat-card">
                    <div class="admin-stat-top"><span>{{ $label }}</span><span class="admin-stat-icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span></div>
                    <strong class="admin-stat-value">{{ $value }}</strong>
                    <div class="admin-stat-note">{{ $note }}</div>
                </article>
            </div>
        @endforeach
    </div>

    @if ($attention['pending_count'] > 0 || $attention['late_success_count'] > 0)
        <section class="admin-panel mb-3 border border-warning">
            <div class="admin-panel-heading">
                <h2><i class="bi bi-exclamation-triangle text-warning me-1"></i> Giao dịch cần chú ý</h2>
                @can('manage-bookings')<a href="{{ route('admin.bookings.index', ['payment_status' => 'pending']) }}" class="btn btn-sm btn-outline-light">Xem đơn đang chờ thanh toán</a>@endcan
            </div>
            <div class="admin-panel-body">
                <p class="mb-2">
                    <strong>{{ $attention['pending_count'] }}</strong> thanh toán online đang chờ ({{ $vnd($attention['pending_amount']) }}),
                    trong đó <strong>{{ $attention['pending_stale'] }}</strong> quá 30 phút.
                    <strong>{{ $attention['late_success_count'] }}</strong> giao dịch thành công đến muộn sau khi đơn đã hủy (cần hoàn tiền thủ công).
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Mã giao dịch</th><th>Cổng</th><th>Đơn</th><th class="text-end">Số tiền</th><th>Tạo lúc</th><th>Loại</th></tr></thead>
                        <tbody>
                            @foreach ($attention['pending_list'] as $payment)
                                <tr><td>{{ $payment->order_ref }}</td><td>{{ \App\Support\Labels::paymentMethod($payment->gateway) }}</td><td>{{ $payment->booking?->booking_code ?? '—' }}</td><td class="text-end">{{ $vnd($payment->amount) }}</td><td>{{ $payment->created_at->format('d/m H:i') }}</td><td><span class="badge text-bg-warning">Đang chờ</span></td></tr>
                            @endforeach
                            @foreach ($attention['late_success_list'] as $event)
                                <tr><td>{{ $event->payment?->order_ref }}</td><td>{{ \App\Support\Labels::paymentMethod($event->gateway) }}</td><td>{{ $event->payment?->booking?->booking_code ?? '—' }}</td><td class="text-end">{{ $vnd($event->payment?->amount) }}</td><td>{{ $event->created_at->format('d/m H:i') }}</td><td><span class="badge text-bg-danger">Thành công muộn</span></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <section class="admin-panel mb-3">
        <div class="admin-panel-heading">
            <h2>Doanh thu theo {{ mb_strtolower($groups[$group]) }}</h2>
            <span class="small text-secondary"><span class="admin-legend-dot is-ticket"></span>Vé <span class="admin-legend-dot ms-2 is-food"></span>Đồ ăn</span>
        </div>
        <div class="admin-panel-body admin-scroll-x">
            @if ($trend->sum(fn ($row) => $row['tickets'] + $row['food']) > 0)
                <div class="admin-revenue-chart" role="img" aria-label="Biểu đồ doanh thu" style="--bars: {{ $trend->count() }}">
                    @foreach ($trend as $bucket)
                        <div class="admin-revenue-day" title="{{ $bucket['label'] }}: vé {{ $vnd($bucket['tickets']) }}, đồ ăn {{ $vnd($bucket['food']) }}, giảm {{ $vnd($bucket['discount']) }}, thực thu {{ $vnd($bucket['net']) }}">
                            <div class="admin-revenue-bar-area">
                                <div class="admin-revenue-stack" style="height: {{ max(2, (int) round(($bucket['tickets'] + $bucket['food']) / $maxTrend * 100)) }}%">
                                    @if ($bucket['food'] > 0)<span class="seg-food" style="flex: {{ $bucket['food'] }}"></span>@endif
                                    @if ($bucket['tickets'] > 0)<span class="seg-ticket" style="flex: {{ $bucket['tickets'] }}"></span>@endif
                                </div>
                            </div>
                            <span class="admin-revenue-label">{{ $bucket['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="admin-empty-state"><i class="bi bi-bar-chart-line" aria-hidden="true"></i> Không có giao dịch thành công trong khoảng thời gian đã chọn.</div>
            @endif
        </div>
    </section>

    <div class="row g-3">
        <div class="col-xl-6">
            <section class="admin-panel h-100">
                <div class="admin-panel-heading"><h2>Theo cụm rạp</h2></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Cụm rạp</th><th class="text-end">Đơn vé</th><th class="text-end">Vé</th><th class="text-end">Đồ ăn</th><th class="text-end">Thực thu</th></tr></thead>
                        <tbody>
                            @forelse ($cinemaRevenue as $row)
                                <tr><td>{{ $row->name }}</td><td class="text-end">{{ number_format($row->orders, 0, ',', '.') }}</td><td class="text-end">{{ $vnd($row->tickets) }}</td><td class="text-end">{{ $vnd($row->food) }}</td><td class="text-end text-warning">{{ $vnd($row->net) }}</td></tr>
                            @empty
                                <tr><td colspan="5"><div class="admin-empty-state">Chưa có rạp được phân công.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="admin-panel h-100">
                <div class="admin-panel-heading"><h2>Phim bán chạy</h2></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Phim</th><th class="text-end">Đơn</th><th class="text-end">Vé</th><th class="text-end">Tiền vé</th></tr></thead>
                        <tbody>
                            @forelse ($movieRevenue as $row)
                                <tr><td>{{ $row->title }}</td><td class="text-end">{{ number_format($row->orders, 0, ',', '.') }}</td><td class="text-end">{{ number_format($row->tickets, 0, ',', '.') }}</td><td class="text-end text-warning">{{ $vnd($row->revenue) }}</td></tr>
                            @empty
                                <tr><td colspan="4"><div class="admin-empty-state">Chưa có doanh thu phim trong kỳ.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="admin-panel h-100">
                <div class="admin-panel-heading"><h2>Đồ ăn bán chạy</h2></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Sản phẩm</th><th class="text-end">Số lượng</th><th class="text-end">Doanh thu</th></tr></thead>
                        <tbody>
                            @forelse ($foodByProduct as $row)
                                <tr><td>{{ $row->product_name }}</td><td class="text-end">{{ number_format((int) $row->quantity, 0, ',', '.') }}</td><td class="text-end text-warning">{{ $vnd($row->revenue) }}</td></tr>
                            @empty
                                <tr><td colspan="3"><div class="admin-empty-state">Chưa bán đồ ăn trong kỳ.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="admin-panel h-100">
                <div class="admin-panel-heading"><h2>Tỷ lệ lấp đầy theo phòng</h2><span class="small text-secondary">Suất chiếu bắt đầu trong kỳ</span></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Rạp / phòng</th><th class="text-end">Suất</th><th class="text-end">Ghế bán / sức chứa</th><th class="text-end">Lấp đầy</th></tr></thead>
                        <tbody>
                            @forelse ($roomOccupancy as $row)
                                <tr><td>{{ $row->cinema }} · {{ $row->room }}</td><td class="text-end">{{ number_format($row->showtimes, 0, ',', '.') }}</td><td class="text-end">{{ number_format($row->sold, 0, ',', '.') }} / {{ number_format($row->capacity, 0, ',', '.') }}</td><td class="text-end">{{ number_format($row->occupancy, 1, ',', '.') }}%</td></tr>
                            @empty
                                <tr><td colspan="4"><div class="admin-empty-state">Không có suất chiếu trong kỳ.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="admin-panel h-100">
                <div class="admin-panel-heading"><h2>Suất chiếu đông nhất</h2></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Suất</th><th>Phim</th><th class="text-end">Ghế bán</th><th class="text-end">Lấp đầy</th></tr></thead>
                        <tbody>
                            @forelse ($topShowtimes as $row)
                                <tr><td>{{ \Illuminate\Support\Carbon::parse($row->starts_at)->format('d/m H:i') }}<div class="small text-secondary">{{ $row->cinema }} · {{ $row->room }}</div></td><td>{{ $row->title }}</td><td class="text-end">{{ $row->sold }} / {{ $row->capacity }}</td><td class="text-end">{{ number_format($row->occupancy, 1, ',', '.') }}%</td></tr>
                            @empty
                                <tr><td colspan="4"><div class="admin-empty-state">Không có suất chiếu trong kỳ.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="admin-panel h-100">
                <div class="admin-panel-heading"><h2>Hoạt động nhân viên</h2></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Nhân viên</th><th class="text-end">Vé tại quầy</th><th class="text-end">Đồ ăn</th><th class="text-end">Vé đã soát</th></tr></thead>
                        <tbody>
                            @forelse ($staffActivity as $row)
                                <tr><td>{{ $row->name }}<div class="small text-secondary">{{ \App\Models\User::roleLabel($row->role) }}</div></td><td class="text-end">{{ $row->ticket_orders }} đơn<div class="small text-secondary">{{ $vnd($row->ticket_revenue) }}</div></td><td class="text-end">{{ $row->food_orders }} đơn<div class="small text-secondary">{{ $vnd($row->food_revenue) }}</div></td><td class="text-end">{{ number_format($row->scans, 0, ',', '.') }}</td></tr>
                            @empty
                                <tr><td colspan="4"><div class="admin-empty-state">Chưa có hoạt động nhân viên trong kỳ.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-12">
            <section class="admin-panel">
                <div class="admin-panel-heading"><h2>Phương thức thanh toán (vé)</h2></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Phương thức</th><th class="text-end">Giao dịch</th><th class="text-end">Thực thu vé</th></tr></thead>
                        <tbody>
                            @forelse ($paymentMethods as $row)
                                <tr><td>{{ $row->method === 'cash_counter' ? 'Tiền mặt tại quầy' : \App\Mail\BookingConfirmedMail::paymentLabel($row->method) }}</td><td class="text-end">{{ number_format($row->transactions, 0, ',', '.') }}</td><td class="text-end text-warning">{{ $vnd($row->revenue) }}</td></tr>
                            @empty
                                <tr><td colspan="3"><div class="admin-empty-state">Chưa có giao dịch thanh toán.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    <p class="small text-secondary mt-3 mb-0">
        Tiền hoàn trả qua cổng thanh toán được theo dõi ở trang Thanh toán; đơn đã hủy/hoàn không tính vào doanh thu (chỉ tính đơn có trạng thái "đã thanh toán").
    </p>
</div>
@endsection
