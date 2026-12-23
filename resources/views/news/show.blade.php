@extends('layouts.app')

@section('title', $post->title.' - YUNFLIMS')

@section('content')
<div class="container py-5">
    @unless ($post->isPublished())
        <div class="alert alert-warning" role="status">Bạn đang xem trước. Bài này {{ mb_strtolower($post->statusLabel()) }}, khách chưa thấy.</div>
    @endunless

    <article class="news-article is-{{ $post->type }}">
        <p class="news-card-meta"><span class="news-card-type">{{ $post->typeLabel() }}</span>{{ $post->dateLabel() }}</p>
        <h1>{{ $post->title }}</h1>
        <p class="news-article-summary">{{ $post->summary }}</p>
        @if ($imageUrl = $post->imageUrl())
            <img src="{{ $imageUrl }}" alt="" class="news-article-photo">
        @endif
        <div class="news-article-body">
            @foreach ($post->paragraphs() as $paragraph)
                <p>{!! nl2br(e($paragraph)) !!}</p>
            @endforeach
        </div>
        <a href="{{ route('news.index') }}" class="btn btn-outline-light"><i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Tin tức &amp; ưu đãi</a>
    </article>

    @if ($others->isNotEmpty())
        <section class="mt-5" aria-labelledby="other-news-title">
            <h2 class="section-title mb-4" id="other-news-title">Tin khác</h2>
            <div class="news-grid">
                @foreach ($others as $other)
                    @include('partials.news-card', ['post' => $other])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
