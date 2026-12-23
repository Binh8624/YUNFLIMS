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
                        <div class="container">
                            <div class="hero-layout">
                                <div class="hero-content">
                                    <span class="hero-kicker">{{ $movie->statusLabel() }}</span>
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
                                    <div class="hero-showtimes">
                                        @if ($showtimes = $movieShowtimes->get($movie->id))
                                            @php($manyCinemas = $showtimes->pluck('room.cinema_id')->unique()->count() > 1)
                                            <h2>Suất {{ \App\Services\Booking\MovieSaleStatus::dayLabel($showtimes->first()->starts_at) }}, bấm giờ để chọn ghế</h2>
                                            <div class="time-strip">
                                                @foreach ($showtimes as $showtime)
                                                    <a href="{{ route('bookings.seats', $showtime) }}" title="{{ $showtime->room->cinema->name }}">
                                                        <strong>{{ $showtime->starts_at->format('H:i') }}</strong>
                                                        <span>{{ $manyCinemas ? $showtime->room->cinema->name : $showtime->room->name }}</span>
                                                    </a>
                                                @endforeach
                                            </div>
                                        @else
                                            <h2>Chưa mở bán vé</h2>
                                            <p class="hero-no-showtime">{{ $movie->status === 'coming_soon' ? $movie->releaseDateLabel().'.' : 'Rạp đang xếp lịch cho phim này.' }} Bạn xem trước thông tin phim, có suất chiếu là giờ hiện ngay tại đây.</p>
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
                                <div class="hero-stage">
                                    @if ($movie->banner_image)
                                        <div class="hero-backdrop">
                                            <img
                                                src="{{ $movie->bannerUrl() }}"
                                                srcset="{{ $movie->bannerUrl(1024) }} 1024w, {{ $movie->bannerUrl() }} 2048w"
                                                sizes="(max-width: 767px) 160vw, 1100px"
                                                alt=""
                                                @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif
                                            >
                                        </div>
                                    @endif
                                    <a href="{{ route('movies.show', $movie) }}" class="hero-poster" tabindex="-1" aria-hidden="true">
                                        <span class="photo-bow"></span>
                                        <img src="{{ $movie->posterUrl(1000) }}" alt="" @unless ($loop->first) loading="lazy" @endunless>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="carousel-item active">
                        <div class="container">
                            <div class="hero-content">
                                <span class="hero-kicker">Rạp chiếu phim YUNFLIMS</span>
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

            <div class="hero-snow" aria-hidden="true"></div>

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
            <div class="hung-movies" id="now-showing-grid">
                @foreach ($nowShowing as $movie)
                    <div class="hung-movies-item" data-genres="{{ implode('|', $movie->genre_labels) }}">@include('partials.hung-movie', ['movie' => $movie, 'showtimes' => $movieShowtimes->get($movie->id, collect())])</div>
                @endforeach
            </div>
            <p class="text-secondary small mt-3 d-none" data-genre-empty>Chưa có phim đang chiếu thuộc thể loại này. <a href="{{ route('movies.index') }}">Xem tất cả phim</a></p>
        @endif
    </section>

    <section class="home-news" id="coming-soon" aria-labelledby="coming-soon-title">
        <div class="container">
            <div class="home-news-heading">
                <h2 id="coming-soon-title">Phim sắp chiếu</h2>
                <a href="{{ route('movies.index', ['status' => 'coming_soon']) }}" class="home-see-all">
                    Xem tất cả <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            </div>

            @if ($comingSoon->isEmpty())
                <p class="mb-0">Hiện chưa có phim sắp chiếu. <a href="{{ route('movies.index') }}">Xem các phim</a></p>
            @else
                <div class="home-news-grid">
                    @foreach ($comingSoon as $movie)
                        <article class="home-news-item">
                            <a href="{{ route('movies.show', $movie) }}" class="home-news-photo" tabindex="-1" aria-hidden="true">
                                <img src="{{ $movie->posterUrl() }}" alt="" loading="lazy">
                            </a>
                            <div class="home-news-copy">
                                @if ($movie->release_date)
                                    <p class="home-news-date" title="{{ $movie->releaseDateLabel() }}"><strong>{{ $movie->release_date->format('d') }}</strong> tháng {{ $movie->release_date->format('n') }}</p>
                                @else
                                    <p class="home-news-date">{{ $movie->releaseDateLabel() }}</p>
                                @endif
                                <h3><a href="{{ route('movies.show', $movie) }}" title="{{ $movie->title }}">{{ $movie->title }}</a></h3>
                                <p class="home-news-meta">{{ implode(' · ', array_slice($movie->genre_labels, 0, 2)) ?: 'Đang cập nhật' }}{{ $movie->is_dubbed ? ' · Có lồng tiếng' : '' }}</p>
                                <div class="home-news-actions">
                                    @if ($movie->nextShowtimeAt())
                                        <a href="{{ route('showtimes.index', ['movie_id' => $movie->id]) }}">Đặt vé sớm</a>
                                    @else
                                        <a href="{{ route('movies.show', $movie) }}">Xem thông tin</a>
                                    @endif
                                    @if ($movie->trailer_url)
                                        @include('partials.trailer-button', ['movie' => $movie, 'class' => 'home-news-trailer'])
                                    @endif
                                </div>
                            </div>
                            @include('partials.favorite-button', ['movie' => $movie])
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="container home-invite" id="promotions" aria-labelledby="promotions-title">
        @include('partials.gift-box')
        <div class="home-invite-copy">
            <h2 id="promotions-title">Quà cho thành viên</h2>
            <p>Mỗi vé đặt online đều được tích điểm. Đổi điểm lấy mã giảm giá, nhận quà sinh nhật và xem các khuyến mãi đang có.</p>
        </div>
        <a href="{{ route('services.vouchers') }}" class="btn btn-red">Xem ưu đãi</a>
    </section>
</div>
@endsection
