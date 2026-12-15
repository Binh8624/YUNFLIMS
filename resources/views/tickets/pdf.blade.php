<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Vé {{ $booking->booking_code }}</title>
<style>
    @page { margin: 22px 26px; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { color: #1d1d1f; font-size: 11px; }
    .brand { background: #111; color: #ffc107; padding: 12px 16px; border-radius: 6px; }
    .brand h1 { margin: 0; font-size: 20px; letter-spacing: 2px; }
    .brand small { color: #ddd; }
    .muted { color: #6c757d; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 4px 0; vertical-align: top; }
    .label { color: #6c757d; width: 32%; }
    h2 { font-size: 16px; margin: 14px 0 4px; }
    h3 { font-size: 12px; margin: 16px 0 6px; text-transform: uppercase; color: #6c757d; letter-spacing: 1px; }
    .ticket { border: 1px dashed #999; border-radius: 6px; margin-bottom: 10px; page-break-inside: avoid; }
    .ticket td { padding: 10px 12px; vertical-align: middle; }
    .seat { font-size: 26px; font-weight: bold; color: #111; }
    .code { font-family: 'DejaVu Sans Mono', monospace; font-size: 12px; letter-spacing: 1px; }
    .qr { width: 118px; text-align: center; border-left: 1px dashed #999; }
    .qr img { width: 110px; height: 110px; }
    .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 9px; background: #eee; }
    .badge-used { background: #f8d7da; color: #842029; }
    .lines td { padding: 4px 0; border-bottom: 1px solid #eee; }
    .right { text-align: right; }
    .total td { font-size: 13px; font-weight: bold; border-bottom: none; padding-top: 8px; }
    .note { margin-top: 16px; padding: 8px 10px; background: #f6f6f6; border-radius: 4px; font-size: 10px; }
</style>
</head>
<body>
@php
    $showtime = $booking->showtime;
    $money = fn ($v) => number_format((float) $v, 0, ',', '.').' đ';
    $seatTypes = ['regular' => 'Thường', 'standard' => 'Thường', 'vip' => 'VIP', 'couple' => 'Đôi'];
@endphp

<div class="brand">
    <table><tr>
        <td><h1>YUNFLIMS</h1><small>VÉ XEM PHIM ĐIỆN TỬ</small></td>
        <td class="right" style="color:#fff">
            Mã đặt vé<br><strong style="font-size:16px;color:#ffc107">{{ $booking->booking_code }}</strong>
        </td>
    </tr></table>
</div>

<h2>{{ $showtime->movie->title }}</h2>
<table class="info">
    <tr><td class="label">Rạp / phòng</td><td>{{ $showtime->room->cinema->name ?? '' }} · {{ $showtime->room->name }}</td></tr>
    @if ($showtime->room->cinema?->address)
        <tr><td class="label">Địa chỉ</td><td>{{ $showtime->room->cinema->address }}</td></tr>
    @endif
    <tr><td class="label">Suất chiếu</td><td><strong>{{ $showtime->starts_at->format('H:i') }}</strong> ngày {{ $showtime->starts_at->format('d/m/Y') }}@if ($showtime->ends_at) (kết thúc khoảng {{ $showtime->ends_at->format('H:i') }})@endif</td></tr>
    @if ($showtime->format)
        <tr><td class="label">Định dạng</td><td>{{ $showtime->format->name }}</td></tr>
    @endif
    @if ($showtime->movie->age_rating)
        <tr><td class="label">Phân loại</td><td>{{ $showtime->movie->age_rating }}</td></tr>
    @endif
    <tr><td class="label">Khách hàng</td><td>{{ $booking->customerDisplayName() }}</td></tr>
    <tr><td class="label">Thanh toán</td><td>{{ $paymentLabel }}@if ($booking->paid_at) · {{ $booking->paid_at->format('d/m/Y H:i') }}@endif</td></tr>
</table>

<h3>Vé ({{ $tickets->count() }} ghế)</h3>
@foreach ($tickets as $ticket)
    <table class="ticket"><tr>
        <td>
            <div class="muted">Ghế</div>
            <div class="seat">{{ $ticket['seat'] }}</div>
            <div>{{ $seatTypes[$ticket['type']] ?? \App\Support\Labels::seatType((string) $ticket['type']) }} · {{ $money($ticket['price']) }}</div>
            @if (! empty($ticket['ticketType']))<div><strong>Vé {{ $ticket['ticketType'] }}</strong> (xuất trình giấy tờ khi vào phòng)</div>@endif
            <div style="margin-top:6px" class="muted">Mã vé</div>
            <div class="code">{{ $ticket['code'] }}</div>
            @if ($ticket['used'])
                <span class="badge badge-used">ĐÃ SỬ DỤNG</span>
            @endif
        </td>
        <td class="qr"><img src="{{ $ticket['qr'] }}" alt="QR {{ $ticket['code'] }}"></td>
    </tr></table>
@endforeach

@if ($concessionOrders->isNotEmpty())
    <h3>Bắp nước</h3>
    @foreach ($concessionOrders as $order)
        <table class="ticket"><tr>
            <td>
                <div class="muted">Mã nhận đồ ăn: <span class="code">{{ $order['code'] }}</span></div>
                <table class="lines" style="margin-top:4px">
                    @foreach ($order['items'] as $item)
                        <tr><td>{{ $item->quantity }} × {{ $item->product_name }}</td><td class="right">{{ $money($item->line_total) }}</td></tr>
                    @endforeach
                </table>
            </td>
            <td class="qr"><img src="{{ $order['qr'] }}" alt="QR {{ $order['code'] }}"></td>
        </tr></table>
    @endforeach
@endif

<h3>Thanh toán</h3>
<table class="lines">
    <tr><td>Tiền vé</td><td class="right">{{ $money($booking->total_amount) }}</td></tr>
    @if ($booking->concessionTotal() > 0)
        <tr><td>Bắp nước</td><td class="right">{{ $money($booking->concessionTotal()) }}</td></tr>
    @endif
    @if ((float) $booking->discount_amount > 0)
        <tr><td>Giảm giá @if ($booking->promotion)({{ $booking->promotion->code }})@endif</td><td class="right">-{{ $money($booking->discount_amount) }}</td></tr>
    @endif
    <tr class="total"><td>Tổng thanh toán</td><td class="right">{{ $money($booking->grandTotal()) }}</td></tr>
</table>

<div class="note">
    Đưa mã QR của từng ghế cho nhân viên soát vé. Mỗi mã chỉ quét được một lần. Vui lòng có mặt trước giờ chiếu 15 phút.
    Không chia sẻ ảnh mã QR cho người khác. Vé được xuất lúc {{ now()->format('d/m/Y H:i') }}.
</div>
</body>
</html>
