@extends('layouts.app')

@section('title', 'Vé của tôi - YUNFLIMS')

@php
    $tabs = [
        null => 'Tất cả',
        'upcoming' => 'Sắp xem',
        'used' => 'Đã xem',
        'pending' => 'Chờ thanh toán',
        'cancelled' => 'Đã hủy',
    ];
    $current = request('status');
    $emptyText = [
        'upcoming' => 'Bạn chưa có vé nào sắp xem.',
        'used' => 'Bạn chưa xem phim nào tại YUNFLIMS.',
        'pending' => 'Không có đơn nào đang chờ thanh toán.',
        'cancelled' => 'Không có vé nào bị hủy.',
    ][$current] ?? 'Bạn chưa đặt vé nào.';
@endphp

@section('content')
<div class="container py-4 py-lg-5 ys-page-xwide">
    <div class="d-flex justify-content-between align-items-end mb-3 flex-wrap gap-3">
        <div>
            <span class="hero-kicker">TÀI KHOẢN CỦA BẠN</span>
            <h1 class="section-title mt-2 mb-0">Vé của tôi</h1>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('payments.history') }}" class="btn btn-sm btn-outline-light"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Giao dịch</a>
            <a href="{{ route('concession-orders.index') }}" class="btn btn-sm btn-outline-light"><i class="bi bi-cup-straw me-1" aria-hidden="true"></i>Đơn đồ ăn</a>
        </div>
    </div>

    <nav class="ticket-tabs mb-4" aria-label="Lọc vé">
        @foreach ($tabs as $key => $label)
            @php
                $active = ($key ?: null) === ($current ?: null);
            @endphp
            <a href="{{ route('bookings.history', $key ? ['status' => $key] : []) }}" class="{{ $active ? 'active' : '' }}" {!! $active ? 'aria-current="page"' : '' !!}>
                {{ $label }}
                <span class="ticket-tab-count">{{ $counts[$key ?: 'all'] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($bookings->isEmpty())
        <div class="ys-empty-state">
            <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
            <p>{{ $emptyText }}</p>
            <a href="{{ route('showtimes.index') }}" class="btn btn-red">Xem lịch chiếu và đặt vé</a>
        </div>
    @else
        <div class="ticket-list">
            @foreach ($bookings as $booking)
                @php
                    $showtime = $booking->showtime;
                    $ended = $showtime->ends_at?->isPast() ?? $showtime->starts_at->isPast();
                    [$stateLabel, $stateClass] = match (true) {
                        $booking->status === 'cancelled' => ['Đã hủy', 'is-cancelled'],
                        $booking->status === 'pending' => ['Chờ thanh toán', 'is-pending'],
                        $ended => ['Đã xem', 'is-used'],
                        default => ['Sắp xem', 'is-upcoming'],
                    };
                    $until = null;
                    if ($stateClass === 'is-upcoming') {
                        $until = $showtime->starts_at->isPast()
                            ? 'Đang chiếu'
                            : 'Còn '.$showtime->starts_at->locale('vi')->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]);
                    }
                @endphp
                <article class="ticket-card {{ $stateClass }}">
                    <a href="{{ route('bookings.show', $booking) }}" class="ticket-card-poster" tabindex="-1" aria-hidden="true">
                        <img loading="lazy" decoding="async" src="{{ $showtime->movie->poster ?: 'https://placehold.co/300x450/1b1b22/e50914?text=YUNFLIMS' }}" alt="">
                    </a>
                    <div class="ticket-card-body">
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <span class="ticket-state">{{ $stateLabel }}</span>
                            @if ($until)
                                <span class="ticket-until"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ $until }}</span>
                            @endif
                        </div>
                        <h2 class="ticket-card-title">
                            <a href="{{ route('bookings.show', $booking) }}">{{ $showtime->movie->title }}</a>
                        </h2>
                        <div class="ticket-card-meta">
                            <span><i class="bi bi-calendar-event" aria-hidden="true"></i> {{ \Illuminate\Support\Str::ucfirst($showtime->starts_at->locale('vi')->translatedFormat('l')) }}, {{ $showtime->starts_at->format('d/m/Y') }}</span>
                            <span><i class="bi bi-clock" aria-hidden="true"></i> {{ $showtime->starts_at->format('H:i') }}</span>
                            <span><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $showtime->room->cinema->name ?? 'YUNFLIMS' }} · {{ $showtime->room->name }}</span>
                        </div>
                        <div class="ticket-card-seats" aria-label="Ghế">
                            @foreach ($booking->bookingSeats as $seat)
                                <span class="ys-seat-chip">{{ $seat->seat->seat_code ?? ($seat->seat->row_number.$seat->seat->seat_number) }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div class="ticket-card-side">
                        <span class="ticket-card-code">{{ $booking->booking_code }}</span>
                        <strong class="ticket-card-total">{{ number_format($booking->grandTotal(), 0, ',', '.') }} đ</strong>
                        @if ($stateClass === 'is-pending')
                            <a href="{{ route('bookings.payment', $booking) }}" class="btn btn-sm btn-red">Thanh toán tiếp</a>
                        @elseif ($stateClass === 'is-upcoming')
                            <a href="{{ route('bookings.show', $booking) }}" class="btn btn-sm btn-red"><i class="bi bi-qr-code me-1" aria-hidden="true"></i>Mở vé</a>
                        @else
                            <a href="{{ route('bookings.show', $booking) }}" class="btn btn-sm btn-outline-light">Xem chi tiết</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-4 d-flex justify-content-center">
            {{ $bookings->links() }}
        </div>
    @endif
</div>
@endsection
