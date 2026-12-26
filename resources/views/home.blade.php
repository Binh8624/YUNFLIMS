@extends('layouts.app')

@section('title', 'YUNFLIMS - Phim hay, đặt vé nhanh')

@section('content')
<div class="home-page">
    <section class="cinema-hero" aria-label="Phim nổi bật">
        <div
            id="featuredMovies"
            class="carousel slide carousel-fade"
            data-home-carousel
            aria-label="Phim nổi bật"
        >
            @if ($bannerMovies->count() > 1)
                <div class="carousel-indicators">
                    @foreach ($bannerMovies as $index => $movie)
                        <button
                            type="button"
                            data-bs-target="#featuredMovies"
                            data-bs-slide-to="{{ $index }}"
                            class="{{ $loop->first ? 'active' : '' }}"
                            @if ($loop->first) aria-current="true" @endif
                            aria-label="Xem phim {{ $movie->title }}"
                        ></button>
                    @endforeach
                </div>
            @endif

            <div class="carousel-inner">
                @forelse ($bannerMovies as $movie)
                    <article class="carousel-item {{ $loop->first ? 'active' : '' }}">
                        @if ($movie->banner_image)
                            <div class="hero-backdrop">
                                <img
                                    src="{{ $movie->bannerUrl() }}"
                                    srcset="{{ $movie->bannerUrl(1024) }} 1024w, {{ $movie->bannerUrl() }} 2048w"
                                    sizes="(max-width: 767px) 160vw, 100vw"
                                    alt=""
                                    @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif
                                >
                            </div>
                        @endif
                        <div class="container">
                            <div class="hero-layout">
                                <div class="hero-content">
                                    <span class="hero-kicker">{{ mb_strtoupper($movie->statusLabel()) }}</span>
                                    <h1 @class(['is-medium' => mb_strlen($movie->title) > 14 && mb_strlen($movie->title) <= 26, 'is-long' => mb_strlen($movie->title) > 26])>{{ $movie->title }}</h1>
                                    {{-- Luôn giữ chỗ cho mô tả để các dòng dưới không bị lệch giữa các phim. --}}
                                    <p class="hero-description">{{ $movie->description }}</p>
                                    <div class="hero-meta" aria-label="Thông tin phim">
                                        @if ($movie->genre_labels)
                                            <span><i class="bi bi-film" aria-hidden="true"></i>{{ implode(' · ', array_slice($movie->genre_labels, 0, 3)) }}</span>
                                        @endif
                                        @if ($movie->duration)
                                            <span><i class="bi bi-clock" aria-hidden="true"></i>{{ $movie->duration }} phút</span>
                                        @endif
                                        @if ($movie->format)
                                            <span><i class="bi bi-badge-3d" aria-hidden="true"></i>{{ $movie->format->name }}</span>
                                        @endif
                                        <span><i class="bi bi-person-check" aria-hidden="true"></i>{{ $movie->ageRatingFullLabel() }}</span>
                                        @if ($movie->is_dubbed)
                                            <span><i class="bi bi-mic" aria-hidden="true"></i>Có lồng tiếng</span>
                                        @endif
                                        @if ($movie->reviews_count > 0)
                                            <span class="hero-score"><i class="bi bi-star-fill" aria-hidden="true"></i>{{ number_format((float) $movie->reviews_avg_rating, 1, ',', '.') }}/5</span>
                                        @endif
                                        @if ($movie->status === 'coming_soon')
                                            <span><i class="bi bi-calendar3" aria-hidden="true"></i>{{ $movie->releaseDateLabel() }}</span>
                                        @endif
                                    </div>
                                    <div class="hero-actions">
                                        @if (! $movie->nextShowtimeAt())
                                            <a href="{{ route('movies.show', $movie) }}" class="btn btn-red">
                                                <i class="bi bi-info-circle me-2" aria-hidden="true"></i>Xem chi tiết
                                            </a>
                                        @else
                                            <a href="{{ route('showtimes.index', ['movie_id' => $movie->id]) }}" class="btn btn-red">
                                                <i class="bi bi-ticket-perforated me-2" aria-hidden="true"></i>Đặt vé phim này
                                            </a>
                                            <a href="{{ route('movies.show', $movie) }}" class="btn btn-outline-light">
                                                Xem chi tiết
                                            </a>
                                        @endif
                                        @if ($movie->trailer_url)
                                            @include('partials.trailer-button', ['movie' => $movie, 'class' => 'btn btn-outline-light'])
                                        @endif
                                    </div>
                                </div>
                                <a href="{{ route('movies.show', $movie) }}" class="hero-poster" tabindex="-1" aria-hidden="true">
                                    <img src="{{ $movie->posterUrl(1000) }}" alt="" @unless ($loop->first) loading="lazy" @endunless>
                                </a>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="carousel-item active">
                        <div class="container">
                            <div class="hero-content">
                                <span class="hero-kicker">RẠP CHIẾU PHIM YUNFLIMS</span>
                                <h1>Sẵn sàng cho bộ phim tiếp theo?</h1>
                                <p class="hero-description">Khám phá các phim đang chiếu và chọn suất phù hợp với bạn.</p>
                                <div class="hero-actions">
                                    <a href="{{ route('movies.index') }}" class="btn btn-red">Xem các phim</a>
                                    <a href="{{ route('showtimes.index') }}" class="btn btn-outline-light">Xem lịch chiếu</a>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforelse
            </div>

            @if ($bannerMovies->count() > 1)
                <button class="carousel-control-prev" type="button" data-bs-target="#featuredMovies" data-bs-slide="prev" aria-label="Phim trước">
                    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#featuredMovies" data-bs-slide="next" aria-label="Phim tiếp theo">
                    <span class="carousel-control-next-icon" aria-hidden="true"></span>
                </button>
            @endif
        </div>
    </section>

    <section class="container home-section" id="news" aria-labelledby="home-news-title">
        <div class="home-section-heading">
            <h2 class="section-title mb-0" id="home-news-title">Sự kiện và thông báo</h2>
            <a href="{{ route('news.index') }}" class="home-see-all">
                Xem tất cả <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        @if ($newsPosts->isEmpty())
            <div class="cinema-panel home-empty-state">
                <i class="bi bi-megaphone" aria-hidden="true"></i>
                <span>Rạp chưa có tin mới. Bạn quay lại sau nhé.</span>
            </div>
        @else
            @include('partials.news-list', ['posts' => $newsPosts, 'level' => 'h3'])
        @endif
    </section>

    @if ($promotions->isNotEmpty())
        <section class="container home-section" id="promotions" aria-labelledby="promotions-title">
            <div class="home-section-heading">
                <h2 class="section-title mb-0" id="promotions-title">Ưu đãi đang có</h2>
                <a href="{{ route('news.index', ['type' => 'offer']) }}" class="home-see-all">
                    Xem tất cả <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            </div>
            @include('partials.promotion-tickets', ['promotions' => $promotions])
        </section>
    @endif
</div>
@endsection
