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

    <section class="container quick-booking-wrap" aria-labelledby="quick-booking-title">
        <form
            class="quick-booking"
            method="GET"
            action="{{ route('showtimes.index') }}"
            data-quick-booking="{{ route('quick-booking.options') }}"
        >
            <h2 class="quick-booking-title" id="quick-booking-title">
                <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>Đặt vé nhanh
            </h2>
            <div class="quick-booking-field">
                <label for="qb-movie">1. Chọn phim</label>
                <select id="qb-movie" name="movie_id" class="form-select" data-qb-step="movie">
                    <option value="">Chọn phim</option>
                    @foreach ($quickMovies as $quickMovie)
                        <option value="{{ $quickMovie->id }}">{{ $quickMovie->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="quick-booking-field">
                <label for="qb-cinema">2. Chọn rạp</label>
                <select id="qb-cinema" name="cinema_id" class="form-select" data-qb-step="cinema" disabled>
                    <option value="">Chọn rạp</option>
                </select>
            </div>
            <div class="quick-booking-field">
                <label for="qb-date">3. Chọn ngày</label>
                <select id="qb-date" name="date" class="form-select" data-qb-step="date" disabled>
                    <option value="">Chọn ngày</option>
                </select>
            </div>
            <div class="quick-booking-field">
                <label for="qb-showtime">4. Chọn suất</label>
                <select id="qb-showtime" class="form-select" data-qb-step="showtime" disabled>
                    <option value="">Chọn giờ chiếu</option>
                </select>
            </div>
            <button type="submit" class="btn btn-red quick-booking-submit" data-qb-submit>
                <i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i><span data-qb-submit-text>Xem suất chiếu</span>
            </button>
            <p class="quick-booking-note" data-qb-note role="status" aria-live="polite">
                @if ($quickMovies->isEmpty())
                    Hiện chưa có suất chiếu nào mở bán. Bạn quay lại sau nhé.
                @endif
            </p>
        </form>
    </section>

    <section class="container home-section" id="movies" aria-labelledby="now-showing-title">
        <div class="home-section-heading">
            <h2 class="section-title mb-0" id="now-showing-title">Phim đang chiếu</h2>
            <a href="{{ route('movies.index', ['status' => 'now_showing']) }}" class="home-see-all">
                Xem tất cả <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        @if ($nowShowing->isEmpty())
            <div class="cinema-panel home-empty-state">
                <i class="bi bi-film" aria-hidden="true"></i>
                <span>Hiện chưa có phim đang chiếu.</span>
                <a href="{{ route('movies.index') }}">Xem các phim</a>
            </div>
        @else
            @php($nowShowingGenres = $nowShowing->flatMap(fn ($movie) => $movie->genre_labels)->unique()->sort(fn ($a, $b) => strcoll($a, $b))->values())
            @if ($nowShowingGenres->count() > 1)
                {{-- Lọc nhanh theo thể loại ngay tại chỗ, không tải lại trang. --}}
                <div class="genre-chips mb-3" role="group" aria-label="Lọc phim đang chiếu theo thể loại" data-genre-filter="#now-showing-grid">
                    <button type="button" class="genre-chip active" data-genre="" aria-pressed="true">Tất cả</button>
                    @foreach ($nowShowingGenres as $genre)
                        <button type="button" class="genre-chip" data-genre="{{ $genre }}" aria-pressed="false">{{ $genre }}</button>
                    @endforeach
                </div>
            @endif
            <div class="home-movies-grid" id="now-showing-grid">
                @foreach ($nowShowing as $movie)
                    <div data-genres="{{ implode('|', $movie->genre_labels) }}">@include('partials.movie-card', ['movie' => $movie])</div>
                @endforeach
            </div>
            <p class="text-secondary small mt-3 d-none" data-genre-empty>Chưa có phim đang chiếu thuộc thể loại này. <a href="{{ route('movies.index') }}">Xem tất cả phim</a></p>
        @endif
    </section>

    <section class="container home-section" id="coming-soon" aria-labelledby="coming-soon-title">
        <div class="home-section-heading">
            <h2 class="section-title mb-0" id="coming-soon-title">Phim sắp chiếu</h2>
            <a href="{{ route('movies.index', ['status' => 'coming_soon']) }}" class="home-see-all">
                Xem tất cả <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        @if ($comingSoon->isEmpty())
            <div class="cinema-panel home-empty-state">
                <i class="bi bi-calendar-event" aria-hidden="true"></i>
                <span>Hiện chưa có phim sắp chiếu.</span>
                <a href="{{ route('movies.index') }}">Xem các phim</a>
            </div>
        @else
            <div class="home-movies-grid">
                @foreach ($comingSoon as $movie)
                    <div>@include('partials.movie-card', ['movie' => $movie])</div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="container home-section" id="promotions" aria-labelledby="promotions-title">
        <h2 class="visually-hidden" id="promotions-title">Ưu đãi</h2>
        <div class="home-promo-strip">
            <div class="home-promo-icon" aria-hidden="true">
                <i class="bi bi-gift"></i>
            </div>
            <div class="home-promo-copy">
                <h3>Ưu đãi dành cho thành viên YUNFLIMS</h3>
                <p>Mỗi vé đặt online đều được tích điểm. Đổi điểm lấy mã giảm giá, nhận quà sinh nhật và xem các khuyến mãi đang có.</p>
            </div>
            <a href="{{ route('services.vouchers') }}" class="btn btn-red">
                Xem ưu đãi <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>
    </section>
</div>
@endsection
