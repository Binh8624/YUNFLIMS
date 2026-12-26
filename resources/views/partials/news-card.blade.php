{{-- Thẻ tin tức, sự kiện, thông báo. Tham số: $post, $level (cấp tiêu đề), $lead (thẻ lớn nằm ngang). --}}
@php($level ??= 'h3')
@php($imageUrl = $post->imageUrl())
<article class="news-card is-{{ $post->type }}{{ ($lead ?? false) ? ' is-lead' : '' }}">
    <div class="news-card-photo" aria-hidden="true">
        @if ($imageUrl)
            <img src="{{ $imageUrl }}" alt="" @unless ($lead ?? false) loading="lazy" @endunless>
        @else
            <span class="news-art"><i class="bi {{ $post->typeIcon() }}"></i></span>
        @endif
    </div>
    <div class="news-card-copy">
        <p class="news-meta">
            <span class="news-type">{{ $post->typeLabel() }}</span>
            <span>{{ $post->hasEnded() ? 'Đã kết thúc' : $post->dateLabel() }}</span>
        </p>
        <{{ $level }} class="news-card-title"><a href="{{ route('news.show', $post) }}">{{ $post->title }}</a></{{ $level }}>
        <p class="news-card-summary">{{ $post->summary }}</p>
        <span class="news-card-more" aria-hidden="true">Đọc tiếp<i class="bi bi-arrow-right"></i></span>
    </div>
</article>
