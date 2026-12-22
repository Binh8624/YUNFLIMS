<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Vé giấy {{ $booking->booking_code }}</title>
<style>
    /* Khổ giấy in nhiệt 80mm: mỗi vé một trang để máy in tự cắt. */
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; width: 74mm; margin: 0 auto; color: #000; background: #fff; }
    .ticket { page-break-after: always; break-after: page; padding: 4px 0 10px; border-bottom: 1px dashed #000; margin-bottom: 10px; }
    .ticket:last-of-type { page-break-after: auto; break-after: auto; }
    .brand { text-align: center; font-weight: 800; font-size: 15px; letter-spacing: .08em; }
    .kind { text-align: center; font-size: 11px; margin-bottom: 4px; }
    .movie { font-size: 15px; font-weight: 800; margin: 6px 0 2px; }
    .seat { font-size: 28px; font-weight: 900; text-align: center; margin: 6px 0; }
    .row { display: flex; justify-content: space-between; gap: 6px; }
    .qr { text-align: center; margin-top: 6px; }
    .qr svg { width: 150px; height: 150px; }
    .code { text-align: center; font-family: 'Courier New', monospace; font-size: 10px; word-break: break-all; }
    .note { font-size: 10px; text-align: center; margin-top: 4px; }
    .actions { margin: 10px 0; text-align: center; }
    @media print { .actions { display: none; } .ticket { border-bottom: 0; } }
</style>
</head>
<body>
@php
    $showtime = $booking->showtime;
    $money = fn ($v) => number_format((float) $v, 0, ',', '.').' đ';
@endphp
@foreach ($booking->bookingSeats->whereNull('released_at') as $bookingSeat)
    <div class="ticket">
        <div class="brand">YUNFLIMS</div>
        <div class="kind">VÉ XEM PHIM · {{ $showtime->room->cinema->name }}</div>
        <div class="movie">{{ $showtime->movie->title }}@if ($showtime->movie->age_rating) ({{ $showtime->movie->age_rating }})@endif</div>
        <div class="row"><span>{{ $showtime->starts_at->format('H:i') }} · {{ $showtime->starts_at->format('d/m/Y') }}</span><span>{{ $showtime->room->name }}@if ($showtime->format) · {{ $showtime->format->name }}@endif</span></div>
        <div class="seat">GHẾ {{ $bookingSeat->seat->seat_code ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number }}</div>
        <div class="row"><span>{{ \App\Services\TicketTypePricing::label($bookingSeat->ticket_type) }}</span><span>{{ $money($bookingSeat->price + (float) $bookingSeat->proof_extra_amount) }}</span></div>
        <div class="qr">{!! $bookingSeat->qrSvg() !!}</div>
        <div class="code">{{ $bookingSeat->ticket_code }}</div>
        <div class="note">Đơn {{ $booking->booking_code }} · Đưa vé này cho nhân viên soát vé ở cửa phòng chiếu.</div>
    </div>
@endforeach
@foreach ($booking->concessionOrders->where('status', 'paid') as $order)
    <div class="ticket">
        <div class="brand">YUNFLIMS</div>
        <div class="kind">VÉ BẮP NƯỚC · {{ $showtime->room->cinema->name }}</div>
        @foreach ($order->items as $item)
            <div class="row"><span>{{ $item->quantity }} × {{ $item->product_name }}</span><span>{{ $money($item->line_total) }}</span></div>
        @endforeach
        <div class="qr">{!! $order->qrSvg() !!}</div>
        <div class="code">{{ $order->order_code }}</div>
        <div class="note">Đơn {{ $booking->booking_code }} · Đưa vé này ở quầy bắp nước để nhận hàng.</div>
    </div>
@endforeach
<div class="actions">
    <button type="button" onclick="window.print()">In vé</button>
    <button type="button" onclick="window.close()">Đóng</button>
</div>
<script>window.addEventListener('load', () => window.print());</script>
</body>
</html>
