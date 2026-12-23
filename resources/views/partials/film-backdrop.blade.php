{{-- Ảnh ngang của phim, đen trắng, mờ dần vào nền ở đầu trang. Phim chưa có ảnh ngang thì bỏ qua. --}}
@if ($movie->banner_image)
    <div class="film-backdrop" aria-hidden="true">
        <img src="{{ $movie->bannerUrl() }}" srcset="{{ $movie->bannerUrl(1024) }} 1024w, {{ $movie->bannerUrl() }} 2048w" sizes="100vw" alt="">
    </div>
@endif
