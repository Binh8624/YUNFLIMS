<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Hóa đơn {{ $booking->booking_code }}</title>
<style>
    /* Khổ giấy in nhiệt 80mm */
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: 'Courier New', monospace; font-size: 12px; width: 74mm; margin: 0 auto; color: #000; background: #fff; }
    h1 { font-size: 16px; text-align: center; margin: 4px 0; }
    .c { text-align: center; } .r { text-align: right; }
    hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .big { font-size: 14px; font-weight: bold; }
    .actions { margin: 10px 0; text-align: center; }
    @media print { .actions { display: none; } }
</style>
</head>
<body>
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))
<h1>RẠP CHIẾU PHIM YUNFLIMS</h1>
<div class="c">{{ $booking->showtime->room->cinema->name }}</div>
@if ($booking->showtime->room->cinema->address)<div class="c">{{ $booking->showtime->room->cinema->address }}</div>@endif
<hr>
<div class="c big">HÓA ĐƠN BÁN HÀNG</div>
<table>
    <tr><td>Mã đơn</td><td class="r">{{ $booking->booking_code }}</td></tr>
    <tr><td>Thời gian</td><td class="r">{{ ($booking->paid_at ?? $booking->created_at)->format('d/m/Y H:i') }}</td></tr>
    <tr><td>Thu ngân</td><td class="r">{{ $booking->seller?->name ?? 'Trực tuyến' }}</td></tr>
    <tr><td>Khách</td><td class="r">{{ $booking->customerDisplayName() }}</td></tr>
</table>
<hr>
<div><strong>{{ $booking->showtime->movie->title }}</strong></div>
<div>{{ $booking->showtime->room->name }} · {{ $booking->showtime->starts_at->format('H:i d/m/Y') }}</div>
<table>
    @foreach ($booking->bookingSeats as $bookingSeat)
        <tr><td>Ghế {{ $bookingSeat->seat->seat_code ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number }}@if (($bookingSeat->ticket_type ?? 'adult') !== 'adult') ({{ \App\Services\TicketTypePricing::label($bookingSeat->ticket_type) }})@endif</td><td class="r">{{ $money($bookingSeat->price) }}</td></tr>
    @endforeach
    @foreach ($booking->concessionOrders->where('status', 'paid') as $order)
        @foreach ($order->items as $item)
            <tr><td>{{ $item->quantity }} x {{ $item->product_name }}</td><td class="r">{{ $money($item->line_total) }}</td></tr>
        @endforeach
    @endforeach
</table>
<hr>
<table>
    <tr><td>Tiền vé</td><td class="r">{{ $money($booking->total_amount) }}</td></tr>
    @if ($booking->concessionTotal() > 0)<tr><td>Đồ ăn</td><td class="r">{{ $money($booking->concessionTotal()) }}</td></tr>@endif
    @if ((float) $booking->discount_amount > 0)<tr><td>Giảm giá {{ $booking->promotion?->code }}</td><td class="r">-{{ $money($booking->discount_amount) }}</td></tr>@endif
    <tr class="big"><td>TỔNG</td><td class="r">{{ $money($booking->grandTotal()) }} đ</td></tr>
    <tr><td>Thanh toán</td><td class="r">{{ $booking->payment_method === 'cash_counter' ? 'Tiền mặt' : \App\Mail\BookingConfirmedMail::paymentLabel($booking->payment_method) }}</td></tr>
</table>
<hr>
<div class="c">Cảm ơn quý khách. Hẹn gặp lại!</div>
<div class="actions">
    <button onclick="window.print()">In hóa đơn</button>
    <button onclick="window.close()">Đóng</button>
</div>
<script>window.addEventListener('load', () => window.print());</script>
</body>
</html>
