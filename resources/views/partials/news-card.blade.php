{{-- Thẻ tin tức, sự kiện, thông báo. Tham số: $post. --}}
<article class="news-card is-{{ $post->type }}">
    <a href="{{ route('news.show', $post) }}" class="news-card-photo" tabindex="-1" aria-hidden="true">
        @if ($imageUrl = $post->imageUrl())
            <img src="{{ $imageUrl }}" alt="" loading="lazy">
        @elseif ($post->type !== \App\Models\NewsPost::TYPE_NEWS)
            <i class="bi {{ $post->type === \App\Models\NewsPost::TYPE_EVENT ? 'bi-calendar-heart' : 'bi-megaphone' }}"></i>
        @endif
    </a>
    <div class="news-card-copy">
        <p class="news-card-meta"><span class="news-card-type">{{ $post->typeLabel() }}</span>{{ $post->dateLabel() }}</p>
        <h3><a href="{{ route('news.show', $post) }}">{{ $post->title }}</a></h3>
        <p class="news-card-summary">{{ $post->summary }}</p>
    </div>
</article>
