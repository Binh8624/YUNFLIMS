{{-- Ảnh phim buộc nơ treo dưới dây đèn ở trang chủ: ảnh, tên và thông tin ngắn. Tham số: $movie. --}}
<article class="hung-movie">
    <div class="hung-photo-space">
        <div class="hung-photo">
            <span class="photo-bow" aria-hidden="true"></span>
            <a href="{{ route('movies.show', $movie) }}" tabindex="-1" aria-hidden="true">
                <img src="{{ $movie->posterUrl() }}" alt="" class="movie-poster" loading="lazy">
            </a>
            @if ($movie->age_rating_verified)
                <span class="movie-age age-{{ $movie->age_rating ?: 'K' }}" title="{{ $movie->ageRatingFullLabel() }}">{{ $movie->ageRatingLabel() }}</span>
            @endif
            @include('partials.favorite-button', ['movie' => $movie])
        </div>
    </div>

    <h3 class="hung-title"><a href="{{ route('movies.show', $movie) }}" title="{{ $movie->title }}">{{ $movie->title }}</a></h3>
    <p class="hung-meta">
        {{ implode(' · ', array_filter([
            $movie->genre_labels[0] ?? 'Đang cập nhật',
            $movie->duration ? $movie->duration.' phút' : null,
            $movie->is_dubbed ? 'Có lồng tiếng' : null,
        ])) }}
        @if (($movie->reviews_count ?? 0) > 0)
            <span class="hung-score" title="Điểm khán giả chấm"><i class="bi bi-star-fill" aria-hidden="true"></i> {{ number_format((float) $movie->reviews_avg_rating, 1, ',', '.') }}</span>
        @endif
    </p>
</article>
