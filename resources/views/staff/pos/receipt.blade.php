@extends('layouts.app')

@section('title', 'Phiếu bán vé '.$booking->booking_code)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center gap-3 mb-3 no-print">
        <a class="btn btn-outline-light" href="{{ route('staff.dashboard') }}">← Quầy bán vé</a>
        <button class="btn btn-red" type="button" onclick="window.print()">In phiếu</button>
    </div>

    <article class="receipt mx-auto bg-white text-dark p-4 rounded">
        <div class="text-center border-bottom pb-3 mb-3">
            <div class="h3 fw-bold mb-1">YUNFLIMS</div>
            <div>{{ $booking->showtime->room->cinema->name }}</div>
            <div class="small text-secondary">Phiếu bán vé tại quầy</div>
        </div>

        <div class="d-flex justify-content-between gap-3">
            <strong>Mã đơn</strong><span>{{ $booking->booking_code }}</span>
        </div>
        <div class="d-flex justify-content-between gap-3">
            <strong>Thời gian</strong><span>{{ $booking->created_at->format('d/m/Y H:i') }}</span>
        </div>
        <div class="d-flex justify-content-between gap-3">
            <strong>Nhân viên</strong><span>{{ auth()->user()->name }}</span>
        </div>

        <hr>
        <h1 class="h5 fw-bold">{{ $booking->showtime->movie->title }}</h1>
        <div>{{ $booking->showtime->starts_at->format('d/m/Y H:i') }} · {{ $booking->showtime->room->name }}</div>
        <div class="mt-2">
            <strong>Ghế:</strong>
            {{ $booking->bookingSeats->map(fn ($bookingSeat) => $bookingSeat->seat->seat_code)->implode(', ') }}
        </div>

        <table class="table table-sm mt-3">
            <thead><tr><th>Hạng ghế</th><th class="text-end">Giá</th></tr></thead>
            <tbody>
                @foreach ($booking->bookingSeats as $bookingSeat)
                    <tr>
                        <td>{{ $bookingSeat->seat->seat_code }} · {{ $bookingSeat->seat->seat_type }}</td>
                        <td class="text-end">{{ number_format((float) $bookingSeat->price, 0, ',', '.') }} đ</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($booking->concessionOrder)
            <h2 class="h6 fw-bold mt-3">Combo</h2>
            <ul class="list-unstyled mb-2">
                @foreach ($booking->concessionOrder->items as $item)
                    <li>{{ $item->product_name }} × {{ $item->quantity }}
                        <span class="float-end">{{ number_format((float) $item->subtotal, 0, ',', '.') }} đ</span>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="d-flex justify-content-between border-top pt-2 fw-bold">
            <span>Tổng thanh toán tiền mặt</span>
            <span>{{ number_format((float) $booking->total_amount + (float) ($booking->concessionOrder?->total_amount ?? 0), 0, ',', '.') }} đ</span>
        </div>
        <div class="text-center mt-4">
            <div class="small text-secondary mb-2">Mã xác nhận vé</div>
            <div class="booking-qr">{!! $booking->qr_code !!}</div>
            <div class="small">{{ $booking->booking_code }}</div>
        </div>
    </article>
</div>

<style>
    .receipt { max-width: 680px; }
    .booking-qr svg { max-width: 180px; height: auto; }
    @media print {
        body { background: #fff !important; color: #111 !important; }
        .navbar, footer, .no-print { display: none !important; }
        .receipt { max-width: 100%; padding: 0 !important; }
        @page { margin: 10mm; }
    }
</style>
@endsection
