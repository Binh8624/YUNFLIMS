
@php($nextShowtime = $movie->nextShowtimeAt())
<article class="movie-card h-100">
    <div class="position-relative">
        <a href="{{ route('movies.show', $movie) }}" class="movie-poster-link text-decoration-none" aria-label="Xem thông tin phim {{ $movie->title }}">
            <img src="{{ $movie->poster ?? 'https://placehold.co/600x900/1b1b22/e50914?text=YUNFLIMS' }}" alt="{{ $movie->title }}" class="movie-poster" loading="lazy">
            <span class="movie-card-tags">
                <span class="badge {{ $movie->status === 'coming_soon' ? 'badge-soon' : 'badge-red' }}">{{ $movie->statusLabel() }}</span>
                @if ($movie->highlightLabel())
                    <span class="badge badge-highlight">{{ $movie->highlightLabel() }}</span>
                @endif
                @if ($movie->is_dubbed)
                    <span class="badge bg-info text-dark">Có lồng tiếng</span>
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
                title="{{ $movie->title }}"
            >
                {{ $movie->title }}
            </a>
        </h3>

        <div class="movie-meta">
            <div class="movie-meta-row">
                <i class="bi bi-film" aria-hidden="true"></i>
                <span>{{ implode(' · ', array_slice($movie->genre_labels, 0, 2)) ?: 'Đang cập nhật' }}</span>
            </div>

            <div class="movie-meta-formats">
                @forelse ($movie->formats as $format)
                    <span class="badge bg-secondary">{{ $format->name }}</span>
                @empty
                    <span class="badge bg-secondary">Định dạng chưa cập nhật</span>
                @endforelse
            </div>

            @if ($movie->duration)
                <div class="movie-meta-row">
                    <i class="bi bi-clock" aria-hidden="true"></i>
                    <span>{{ $movie->duration }} phút</span>
                </div>
            @endif

            <div class="movie-meta-row">
                <i class="bi bi-person-check" aria-hidden="true"></i>
                <span>{{ $movie->ageRatingFullLabel() }}</span>
            </div>

            {{-- Phim nào cũng có dòng này để các thẻ cùng hàng cao bằng nhau. --}}
            @if ($nextShowtime)
                <div class="movie-meta-row is-on-sale">
                    <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                    <span>Chiếu {{ \App\Services\Booking\MovieSaleStatus::label($nextShowtime) }}</span>
                </div>
            @elseif ($movie->status === 'coming_soon')
                <div class="movie-meta-row">
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    <span>{{ $movie->releaseDateLabel() }}</span>
                </div>
            @else
                <div class="movie-meta-row">
                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                    <span>Chưa mở bán vé</span>
                </div>
            @endif
        </div>

        <div class="movie-card-actions">
            @if ($nextShowtime)
                <a href="{{ route('showtimes.index', ['movie_id' => $movie->id]) }}" class="btn btn-red btn-sm movie-book-cta">{{ $movie->status === 'coming_soon' ? 'Đặt vé sớm' : 'Đặt vé' }}</a>
            @else
                <a href="{{ route('movies.show', $movie) }}" class="btn btn-outline-light btn-sm movie-book-cta">Xem thông tin</a>
            @endif
            @if ($movie->trailer_url)
                @include('partials.trailer-button', ['movie' => $movie, 'class' => 'btn btn-outline-light btn-sm movie-trailer-icon', 'iconOnly' => true])
            @endif
        </div>
    </div>
</article>
