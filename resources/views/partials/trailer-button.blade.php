{{--
    Nút xem đoạn giới thiệu phim. Video YouTube mở trong khung nổi ngay trên trang,
    đường dẫn khác mở ở thẻ mới. Tham số: $movie, $class, $iconOnly (mặc định false).
--}}
@php($embedUrl = $movie->trailerEmbedUrl())
<a href="{{ $movie->trailer_url }}"
   target="_blank"
   rel="noopener noreferrer"
   class="{{ $class ?? 'btn btn-outline-light' }}"
   @if ($embedUrl) data-trailer-src="{{ $embedUrl }}" data-trailer-title="{{ $movie->title }}" @endif
   aria-label="Xem đoạn giới thiệu phim {{ $movie->title }}">
    @if ($iconOnly ?? false)
        <i class="bi bi-play-fill" aria-hidden="true"></i>
    @else
        <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Xem giới thiệu
    @endif
</a>
