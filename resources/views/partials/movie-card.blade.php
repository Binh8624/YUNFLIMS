
<article class="movie-card h-100">
    <div class="position-relative">
        <a href="{{ route('movies.show', $movie) }}" class="movie-poster-link text-decoration-none" aria-label="Xem thông tin phim {{ $movie->title }}">
            <img src="{{ $movie->poster ?? 'https://placehold.co/600x900/1b1b22/e50914?text=YUNFLIMS' }}" alt="{{ $movie->title }}" class="movie-poster" loading="lazy">
            <span class="movie-card-tags">
                <span class="badge {{ $movie->status === 'coming_soon' ? 'badge-soon' : 'badge-red' }}">{{ $movie->statusLabel() }}</span>
                @if ($movie->highlightLabel())
                    <span class="badge badge-highlight">{{ $movie->highlightLabel() }}</span>
                @endif
            </span>
            @if ($movie->age_rating_verified)
                <span class="movie-age age-{{ $movie->age_rating ?: 'K' }}" title="{{ $movie->ageRatingFullLabel() }}">{{ $movie->ageRatingLabel() }}</span>
            @endif
            @if (($movie->reviews_count ?? 0) > 0)
                <span class="movie-poster-score" title="Điểm khán giả chấm">
                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                    {{ number_format((float) $movie->reviews_avg_rating, 1, ',', '.') }}
                </span>
            @endif

        </a>

        @auth
            <form
                method="POST"
                action="{{ route('movies.favorite', $movie) }}"
                class="position-absolute top-0 end-0 p-2"
            >
                @csrf

                <button
                    type="submit"
                    class="btn btn-sm rounded-circle {{ auth()->user()->isFavoriteMovie($movie) ? 'btn-light text-danger' : 'btn-dark border border-light text-light' }}"
                    aria-label="{{ auth()->user()->isFavoriteMovie($movie) ? 'Bỏ thích phim' : 'Thêm phim yêu thích' }}"
                >
                    <i class="bi {{ auth()->user()->isFavoriteMovie($movie) ? 'bi-heart-fill' : 'bi-heart' }}"></i>
                </button>
            </form>
        @endauth
    </div>

    <div class="movie-info">
        <h3 class="movie-title">
            <a
                href="{{ route('movies.show', $movie) }}"
                class="text-white text-decoration-none"
            >
                {{ $movie->title }}
            </a>
        </h3>

        <p class="movie-meta mb-3">
            <i class="bi bi-film"></i>
            {{ implode(' · ', array_slice($movie->genre_labels, 0, 2)) ?: 'Đang cập nhật' }}

            <br>

            <span class="d-inline-flex flex-wrap gap-1 mt-1">
                @forelse ($movie->formats as $format)
                    <span class="badge bg-secondary">{{ $format->name }}</span>
                @empty
                    <span class="badge bg-secondary">Định dạng chưa cập nhật</span>
                @endforelse
            </span>

            @if ($movie->duration)
                <br>
                <i class="bi bi-clock"></i>
                {{ $movie->duration }} phút
            @endif

            <br>
            <i class="bi bi-person-check"></i>
            {{ $movie->ageRatingFullLabel() }}

            @if ($movie->status === 'coming_soon')
                <br>
                <i class="bi bi-calendar3"></i>
                <span>{{ $movie->releaseDateLabel() }}</span>
            @endif
        </p>

        <div class="movie-card-actions">

            @if ($movie->status === 'coming_soon')
                @if ($movie->trailer_url)
                    <a
                        href="{{ $movie->trailer_url }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-red btn-sm"
                        aria-label="Xem trailer phim {{ $movie->title }}"
                    >
                        <i class="bi bi-play-fill" aria-hidden="true"></i>
                        Trailer
                    </a>
                @else
                    <span class="badge text-bg-secondary align-self-center">
                        Sắp chiếu
                    </span>
                @endif
            @else
                <a href="{{ route('showtimes.index', ['movie_id' => $movie->id]) }}" class="btn btn-red btn-sm movie-book-cta">Đặt vé</a>
                @if ($movie->trailer_url)
                    <a href="{{ $movie->trailer_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-light btn-sm movie-trailer-icon" aria-label="Xem trailer phim {{ $movie->title }}">
                        <i class="bi bi-play-fill" aria-hidden="true"></i>

                    </a>
                @endif
            @endif
        </div>
    </div>
</article>
