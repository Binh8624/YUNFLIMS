@extends('layouts.staff')

@section('title', 'Sơ đồ ghế - Khu vực nhân viên')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <span class="hero-kicker">SƠ ĐỒ GHẾ (CHỈ XEM)</span>
            <h1 class="h4 mt-2 mb-1">{{ $showtime->movie?->title }}</h1>
            <p class="text-secondary mb-0">
                {{ $showtime->room?->cinema?->name }} · {{ $showtime->room?->name }} ·
                {{ $showtime->starts_at->format('d/m/Y H:i') }} · {{ $showtime->format?->name }}
            </p>
        </div>
        <a href="{{ route('staff.schedule', ['date' => $showtime->starts_at->toDateString()]) }}" class="btn btn-outline-light">Quay lại lịch chiếu</a>
    </div>

    @php
        $labels = ['available' => 'Còn trống', 'held' => 'Đang được giữ', 'booked' => 'Đã bán', 'inactive' => 'Không sử dụng'];
        $classes = ['available' => 'btn-outline-success', 'held' => 'btn-warning', 'booked' => 'btn-secondary', 'inactive' => 'btn-dark'];
        $counts = $seats->countBy('status');
    @endphp

    <div class="d-flex flex-wrap gap-3 mb-3 small" id="seat-legend">
        @foreach ($labels as $status => $label)
            <span><span class="btn btn-sm {{ $classes[$status] }} disabled py-0" aria-hidden="true">&nbsp;&nbsp;</span>
                {{ $label }}: <strong data-count="{{ $status }}">{{ $counts[$status] ?? 0 }}</strong></span>
        @endforeach
        <span class="text-secondary" id="seat-refresh" role="status" aria-live="polite">Tự cập nhật mỗi 10 giây</span>
    </div>

    <div class="text-center text-secondary small mb-2">MÀN HÌNH</div>
    <div class="d-flex flex-column gap-2 align-items-center">
        @foreach ($rows as $row => $rowSeats)
            <div class="d-flex flex-wrap gap-1 justify-content-center">
                @foreach ($rowSeats as $seat)
                    <span class="btn btn-sm {{ $classes[$seat['status']] }} disabled" style="min-width:3rem"
                          data-seat-id="{{ $seat['id'] }}" title="{{ $seat['code'] }} · {{ $labels[$seat['status']] }}">
                        {{ $seat['code'] }}
                    </span>
                @endforeach
            </div>
        @endforeach
    </div>
</div>

<script>
    (() => {
        const classes = @json($classes);
        const refreshLabel = document.getElementById('seat-refresh');
        async function refresh() {
            if (document.hidden) return;
            try {
                const response = await fetch(window.location.href, { headers: { 'Accept': 'application/json' } });
                if (!response.ok) throw new Error();
                const data = await response.json();
                const counts = {};
                data.seats.forEach((seat) => {
                    counts[seat.status] = (counts[seat.status] || 0) + 1;
                    const element = document.querySelector('[data-seat-id="' + seat.id + '"]');
                    if (!element) return;
                    Object.values(classes).forEach((className) => element.classList.remove(className));
                    element.classList.add(classes[seat.status]);
                });
                document.querySelectorAll('[data-count]').forEach((element) => {
                    element.textContent = counts[element.dataset.count] || 0;
                });
                refreshLabel.textContent = 'Cập nhật lúc ' + new Date().toLocaleTimeString('vi-VN');
            } catch (error) {
                refreshLabel.textContent = 'Không cập nhật được sơ đồ ghế. Vui lòng kiểm tra kết nối.';
            }
        }
        window.setInterval(refresh, 10000);
    })();
</script>
@endsection
