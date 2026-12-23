{{-- Ảnh phim ghim trên bảng ở trang chủ: ảnh, thông tin ngắn và các giờ chiếu bấm được. Tham số: $movie, $showtimes. --}}
{{-- Nhiều rạp cùng chiếu thì ghi tên rạp thay cho tên phòng. --}}
@php($manyCinemas = $showtimes->pluck('room.cinema_id')->unique()->count() > 1)
<article class="pinned-movie">
    <div class="pinned-photo-space">
        <div class="pinned-photo">
            <span class="photo-pin" aria-hidden="true"></span>
            <a href="{{ route('movies.show', $movie) }}" class="pinned-photo-link" title="{{ $movie->title }}">
                <img src="{{ $movie->posterUrl() }}" alt="" class="movie-poster" loading="lazy">
                <h3>{{ $movie->title }}</h3>
            </a>
            @if ($movie->age_rating_verified)
                <span class="movie-age age-{{ $movie->age_rating ?: 'K' }}" title="{{ $movie->ageRatingFullLabel() }}">{{ $movie->ageRatingLabel() }}</span>
            @endif
            @include('partials.favorite-button', ['movie' => $movie])
        </div>
    </div>

    <p class="pinned-meta">
        {{ implode(' · ', array_filter([
            $movie->genre_labels[0] ?? 'Đang cập nhật',
            $movie->duration ? $movie->duration.' phút' : null,
            $movie->formats->pluck('name')->implode(', ') ?: null,
            $movie->is_dubbed ? 'Có lồng tiếng' : null,
        ])) }}
        @if (($movie->reviews_count ?? 0) > 0)
            <span class="pinned-score" title="Điểm khán giả chấm"><i class="bi bi-star-fill" aria-hidden="true"></i> {{ number_format((float) $movie->reviews_avg_rating, 1, ',', '.') }}</span>
        @endif
    </p>

    @if ($showtimes->isNotEmpty())
        <p class="pinned-day">Chiếu {{ \App\Services\Booking\MovieSaleStatus::dayLabel($showtimes->first()->starts_at) }}</p>
        <ul class="pinned-times">
            @foreach ($showtimes->take(3) as $showtime)
                <li>
                    <a href="{{ route('bookings.seats', $showtime) }}" title="{{ $showtime->room->cinema->name }}">
                        <strong>{{ $showtime->starts_at->format('H:i') }}</strong><span>{{ $manyCinemas ? $showtime->room->cinema->name : $showtime->room->name }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <p class="pinned-day is-closed">Chưa mở bán vé</p>
    @endif

    <div class="pinned-actions">
        @if ($showtimes->isNotEmpty())
            <a href="{{ route('showtimes.index', ['movie_id' => $movie->id]) }}" class="btn btn-red btn-sm">Đặt vé</a>
        @else
            <a href="{{ route('movies.show', $movie) }}" class="btn btn-outline-light btn-sm">Xem thông tin</a>
        @endif
        @if ($movie->trailer_url)
            @include('partials.trailer-button', ['movie' => $movie, 'class' => 'btn btn-outline-light btn-sm movie-trailer-icon', 'iconOnly' => true])
        @endif
    </div>
</article>
