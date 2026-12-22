@extends('layouts.app')

@section('title', 'Xác minh vé - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="card bg-dark border-success text-white mx-auto ys-page-narrow">
        <div class="card-body p-4 text-center">

            @if ($ticket?->ticket_status === 'used' || (! $ticket && ($booking->ticket_status ?? 'available') === 'used'))
                <i class="bi bi-exclamation-octagon-fill text-warning display-4"></i>
                <h1 class="h3 mt-3">Vé đã được sử dụng</h1>
                <p class="text-secondary">Mã vé này đã được quét và không thể sử dụng lại.</p>
            @elseif ($ticket)
                <i class="bi bi-patch-check-fill text-success display-4"></i>
                <h1 class="h3 mt-3">Vé hợp lệ</h1>
                <p class="text-secondary">Vé giấy của một ghế, đưa nhân viên soát vé ở cửa phòng chiếu.</p>
            @elseif ($booking->tickets_printed_at)
                <i class="bi bi-info-circle-fill text-warning display-4"></i>
                <h1 class="h3 mt-3">Đơn đã in vé giấy</h1>
                <p class="text-secondary">Khi vào phòng chiếu, hãy đưa vé giấy của từng ghế cho nhân viên soát vé.</p>
            @else
                <i class="bi bi-patch-check-fill text-success display-4"></i>
                <h1 class="h3 mt-3">Đơn đã thanh toán</h1>
                <p class="text-secondary">Đây là mã của cả đơn. Mời khách mang mã này ra quầy để in vé giấy; vé giấy mới dùng để vào phòng chiếu.</p>
            @endif
            <hr class="border-secondary">
            <dl class="row text-start mb-0">
                <dt class="col-sm-4">{{ $ticket ? 'Mã vé' : 'Mã đơn' }}</dt><dd class="col-sm-8">{{ $ticket?->ticket_code ?? $booking->booking_code }}</dd>
                <dt class="col-sm-4">Phim</dt><dd class="col-sm-8">{{ $booking->showtime->movie->title }}</dd>
                <dt class="col-sm-4">Rạp / phòng</dt><dd class="col-sm-8">{{ $booking->showtime->room->cinema->name }} / {{ $booking->showtime->room->name }}</dd>
                <dt class="col-sm-4">Suất chiếu</dt><dd class="col-sm-8">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</dd>
                @if ($canSeeDetails)
                <dt class="col-sm-4">Ghế</dt><dd class="col-sm-8">{{ $ticket?->seat?->seat_code ?? ($ticket ? $ticket->seat?->row_number.$ticket->seat?->seat_number : $booking->bookingSeats->map(fn ($item) => $item->seat->seat_code ?? ($item->seat->row_number . $item->seat->seat_number))->join(', ')) }}</dd>
                @if ($ticket)
                    <dt class="col-sm-4">Giá vé</dt><dd class="col-sm-8">{{ number_format((float) $ticket->price, 0, ',', '.') }} đ</dd>
                    <dt class="col-sm-4">Trạng thái</dt><dd class="col-sm-8">{{ $ticket->ticket_status === 'used' ? 'Đã sử dụng' : 'Chưa sử dụng' }}</dd>
                @endif
                @endif
            </dl>
            @unless ($canSeeDetails)
                <p class="small text-secondary mt-3 mb-0">Số ghế chỉ hiện với chủ đơn (đã đăng nhập) và nhân viên rạp.</p>
            @endunless
        </div>
    </div>
</div>
@endsection
