{{-- Lịch chiếu 7 ngày của một phim: dải ngày vuốt ngang, bấm giờ là sang chọn ghế. --}}
<section class="ys-panel movie-schedule" id="schedule" aria-labelledby="movie-schedule-title">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 id="movie-schedule-title" class="ys-panel-title mb-0"><i class="bi bi-calendar2-week" aria-hidden="true"></i>Lịch chiếu</h2>
        <a href="{{ route('showtimes.index', array_filter(['movie_id' => $movie->id, 'date' => $date])) }}" class="home-see-all small">
            Lịch chiếu tổng hợp<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </a>
    </div>

    @if ($scheduleDays->sum('count') === 0)
        <div class="movie-schedule-empty">
            <i class="bi bi-calendar-x" aria-hidden="true"></i>
            <div>
                @if ($nextShowtime = $movie->nextShowtimeAt())
                    <strong class="d-block text-white">7 ngày tới chưa có suất.</strong>
                    Suất gần nhất lúc {{ \App\Services\Booking\MovieSaleStatus::label($nextShowtime) }}.
                    <a href="{{ route('showtimes.index', ['movie_id' => $movie->id, 'date' => $nextShowtime->toDateString()]) }}">Xem lịch ngày này</a>
                @else
                    <strong class="d-block text-white">Phim chưa mở bán vé.</strong>
                    @if ($movie->status === 'coming_soon' && $movie->release_date?->isFuture())
                        Dự kiến khởi chiếu {{ $movie->release_date->format('d/m/Y') }}, giờ chiếu sẽ hiện ở đây khi rạp mở bán.
                    @else
                        Giờ chiếu sẽ hiện ở đây khi rạp mở bán.
                    @endif
                    <a href="{{ route('showtimes.index') }}">Xem các phim đang bán vé</a>
                @endif
            </div>
        </div>
    @else
    <div class="date-strip" role="tablist" aria-label="Chọn ngày xem phim">
        @foreach ($scheduleDays as $day)
            @php($isActive = $day['key'] === $firstScheduleDay)
            <button type="button"
                    class="date-chip{{ $isActive ? ' active' : '' }}{{ $day['count'] === 0 ? ' is-empty' : '' }}"
                    id="date-tab-{{ $day['key'] }}"
                    role="tab"
                    data-bs-toggle="pill"
                    data-bs-target="#date-pane-{{ $day['key'] }}"
                    aria-controls="date-pane-{{ $day['key'] }}"
                    aria-selected="{{ $isActive ? 'true' : 'false' }}">
                <span class="date-chip-weekday">{{ $day['label'] }}</span>
                <strong class="date-chip-day">{{ $day['date']->format('d') }}</strong>
                <span class="date-chip-month">Th{{ $day['date']->format('n') }}</span>
                <span class="visually-hidden">{{ $day['count'] > 0 ? $day['count'].' suất chiếu' : 'không có suất chiếu' }}</span>
            </button>
        @endforeach
    </div>

    <div class="tab-content mt-3">
        @foreach ($scheduleDays as $day)
            @php($isActive = $day['key'] === $firstScheduleDay)
            <div class="tab-pane fade{{ $isActive ? ' show active' : '' }}" id="date-pane-{{ $day['key'] }}" role="tabpanel" aria-labelledby="date-tab-{{ $day['key'] }}" tabindex="0">
                @forelse ($day['cinemas'] as $cinemaShowtimes)
                    @php($cinema = $cinemaShowtimes->first()->room->cinema)
                    <div class="movie-schedule-cinema">
                        <div class="movie-schedule-cinema-name">
                            <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                            <strong>{{ $cinema->name }}</strong>
                            @if ($cinema->address)<span class="text-secondary small">· {{ $cinema->address }}</span>@endif
                        </div>
                        <div class="schedule-time-list">
                            @foreach ($cinemaShowtimes as $showtime)
                                @php($hasSeats = $showtime->room->active_seats_count > 0 && $showtime->unavailable_seats_count < $showtime->room->active_seats_count)
                                @if ($hasSeats)
                                    <a href="{{ route('bookings.seats', $showtime) }}" class="schedule-time" aria-label="Suất {{ $showtime->starts_at->format('H:i') }} ngày {{ $showtime->starts_at->format('d/m') }}, {{ $showtime->room->name }}, {{ $showtime->format?->name }}">
                                        <strong>{{ $showtime->starts_at->format('H:i') }}</strong>
                                        <small class="schedule-time-end">đến {{ $showtime->ends_at->format('H:i') }}</small>
                                        <small>{{ $showtime->format?->name }} · {{ $showtime->room->name }}{{ $showtime->is_special ? " · Đặc biệt" : "" }}</small>
                                    </a>
                                @else
                                    <span class="schedule-time is-unavailable" aria-label="Suất {{ $showtime->starts_at->format('H:i') }} đã hết ghế">
                                        <strong>{{ $showtime->starts_at->format('H:i') }}</strong>
                                        <small>Hết ghế</small>
                                    </span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="movie-schedule-empty">
                        <i class="bi bi-calendar-x" aria-hidden="true"></i>
                        @if ($movie->status === 'coming_soon')
                            Phim sắp chiếu, chưa mở bán vé ngày này.
                        @else
                            Ngày này chưa có suất chiếu. Bạn chọn ngày khác nhé.
                        @endif
                    </div>
                @endforelse
            </div>
        @endforeach
    </div>
    @endif
</section>
