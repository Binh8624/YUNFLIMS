{{-- Phân tích trong kỳ: giờ đông khách, phim bán chạy, tỷ lệ lấp ghế theo phòng. Một chuỗi số liệu mỗi biểu đồ nên không cần chú giải. --}}
@php
    $maxHourTickets = max(1, (int) $hourlyTickets->max('tickets'));
    $peakHour = $hourlyTickets->sortByDesc('tickets')->first();
    $maxMovieRevenue = max(1, (float) $topMovies->max('revenue'));
@endphp
<div class="row g-3 mb-3">
    <div class="col-xl-5">
        <section class="admin-panel h-100">
            <div class="admin-panel-heading">
                <div>
                    <h2>Giờ đông khách</h2>
                    <div class="small text-secondary mt-1">
                        Vé đã bán theo giờ bắt đầu suất chiếu
                        @if (($peakHour['tickets'] ?? 0) > 0)
                            · Cao điểm {{ sprintf('%02d:00', $peakHour['hour']) }} ({{ $peakHour['tickets'] }} vé)
                        @endif
                    </div>
                </div>
            </div>
            <div class="admin-panel-body">
                @if ($hourlyTickets->sum('tickets') > 0)
                    <div class="admin-revenue-chart admin-hour-chart" role="img" aria-label="Biểu đồ số vé theo giờ chiếu">
                        @foreach ($hourlyTickets as $slot)
                            @php($height = $slot['tickets'] > 0 ? max(3, (int) round($slot['tickets'] / $maxHourTickets * 100)) : 0)
                            <div class="admin-revenue-day" title="{{ sprintf('%02d:00–%02d:59', $slot['hour'], $slot['hour']) }}: {{ $slot['tickets'] }} vé">
                                <div class="admin-revenue-bar-area">
                                    @if ($height > 0)<span class="admin-revenue-bar" style="height: {{ $height }}%"></span>@endif
                                </div>
                                <span class="admin-revenue-label">{!! $slot['hour'] % 2 === 0 ? e($slot['hour'].'h') : '&nbsp;' !!}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="admin-empty-state"><i class="bi bi-clock-history" aria-hidden="true"></i>Chưa có vé bán trong kỳ này.</div>
                @endif
            </div>
        </section>
    </div>
    <div class="col-xl-4">
        <section class="admin-panel h-100">
            <div class="admin-panel-heading">
                <div>
                    <h2>Phim bán chạy</h2>
                    <div class="small text-secondary mt-1">5 phim có doanh thu vé cao nhất</div>
                </div>
            </div>
            <div class="admin-panel-body">
                @forelse ($topMovies as $movie)
                    <div class="admin-hbar" title="{{ $movie->title }}: {{ number_format((float) $movie->revenue, 0, ',', '.') }} đ · {{ (int) $movie->tickets }} vé">
                        <div class="admin-hbar-label">
                            <span class="text-truncate">{{ $movie->title }}</span>
                            <span class="admin-hbar-value">{{ number_format((float) $movie->revenue, 0, ',', '.') }} đ</span>
                        </div>
                        <div class="admin-hbar-track"><span class="admin-hbar-fill" style="width: {{ max(2, (int) round((float) $movie->revenue / $maxMovieRevenue * 100)) }}%"></span></div>
                    </div>
                @empty
                    <div class="admin-empty-state"><i class="bi bi-film" aria-hidden="true"></i>Chưa có phim nào bán được vé trong kỳ này.</div>
                @endforelse
            </div>
        </section>
    </div>
    <div class="col-xl-3">
        <section class="admin-panel h-100">
            <div class="admin-panel-heading">
                <div>
                    <h2>Tỷ lệ lấp ghế</h2>
                    <div class="small text-secondary mt-1">Theo phòng, các suất trong kỳ</div>
                </div>
            </div>
            <div class="admin-panel-body">
                @forelse ($roomOccupancy as $room)
                    <div class="admin-hbar" title="{{ $room->cinema }} – {{ $room->room }}: {{ (int) $room->sold }}/{{ (int) $room->capacity }} ghế, {{ (int) $room->showtimes }} suất">
                        <div class="admin-hbar-label">
                            <span class="text-truncate">{{ $room->room }}</span>
                            <span class="admin-hbar-value">{{ rtrim(rtrim(number_format((float) $room->occupancy, 1, ',', ''), '0'), ',') }}%</span>
                        </div>
                        <div class="admin-hbar-track"><span class="admin-hbar-fill" style="width: {{ min(100, max(2, (int) round((float) $room->occupancy))) }}%"></span></div>
                    </div>
                @empty
                    <div class="admin-empty-state"><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>Chưa có suất chiếu trong kỳ này.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>
