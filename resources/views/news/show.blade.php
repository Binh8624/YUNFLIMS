@extends('layouts.app')

@php($imageUrl = $post->imageUrl())
@section('title', $post->title.' - YUNFLIMS')
@section('share_description', $post->summary)
@if ($imageUrl)
    @section('share_image', $imageUrl)
@endif

@section('content')
<div class="container py-5">
    @unless ($post->isPublished())
        <div class="alert alert-warning mb-4" role="status">
            Bạn đang xem trước. Bài này {{ mb_strtolower($post->statusLabel()) }}, khách chưa thấy.
            <a href="{{ route('admin.news-posts.edit', $post) }}" class="alert-link">Sửa bài</a>
        </div>
    @endunless

    <a href="{{ route('news.index') }}" class="news-back"><i class="bi bi-arrow-left" aria-hidden="true"></i>Tin tức &amp; ưu đãi</a>

    <div class="news-layout">
        <article class="news-article is-{{ $post->type }}">
            <header>
                <p class="news-meta">
                    <span class="news-type">{{ $post->typeLabel() }}</span>
                    @if ($post->event_starts_on || $post->event_ends_on)
                        <span><i class="bi bi-calendar3 me-2" aria-hidden="true"></i>{{ $post->dateLabel() }}{{ $post->hasEnded() ? ' (đã kết thúc)' : '' }}</span>
                    @endif
                    <span>Đăng ngày {{ $post->published_at->format('d/m/Y') }}</span>
                </p>
                <h1>{{ $post->title }}</h1>
                <p class="news-article-summary">{{ $post->summary }}</p>
            </header>
            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="" class="news-article-photo">
            @endif
            <div class="news-article-body">
                @foreach ($post->blocks() as $block)
                    @if ($block['type'] === 'heading')
                        <h2>{{ $block['lines'][0] }}</h2>
                    @elseif ($block['type'] === 'list')
                        <ul>@foreach ($block['lines'] as $line)<li>{!! \App\Models\NewsPost::lineHtml($line) !!}</li>@endforeach</ul>
                    @else
                        <p>{!! implode('<br>', array_map(\App\Models\NewsPost::lineHtml(...), $block['lines'])) !!}</p>
                    @endif
                @endforeach
            </div>
            <div class="news-article-foot">
                <a href="{{ route('showtimes.index') }}" class="btn btn-red"><i class="bi bi-ticket-perforated me-2" aria-hidden="true"></i>Xem lịch chiếu</a>
                <button type="button" class="btn btn-outline-light" data-copy-text="{{ route('news.show', $post) }}">
                    <i class="bi bi-link-45deg me-2" aria-hidden="true"></i><span data-copy-label aria-live="polite">Chép đường dẫn bài này</span>
                </button>
            </div>
        </article>

        @if ($others->isNotEmpty())
            <aside class="news-aside" aria-labelledby="other-news-title">
                <h2 class="section-title" id="other-news-title">Tin khác</h2>
                @foreach ($others as $other)
                    <a href="{{ route('news.show', $other) }}" class="news-aside-item is-{{ $other->type }}">
                        <span class="news-aside-photo" aria-hidden="true">
                            @if ($otherImage = $other->imageUrl())
                                <img src="{{ $otherImage }}" alt="" loading="lazy">
                            @else
                                <span class="news-art"><i class="bi {{ $other->typeIcon() }}"></i></span>
                            @endif
                        </span>
                        <span class="news-aside-copy">
                            <strong>{{ $other->title }}</strong>
                            <small>{{ $other->typeLabel() }} · {{ $other->dateLabel() }}</small>
                        </span>
                    </a>
                @endforeach
            </aside>
        @endif
    </div>
</div>
@endsection
