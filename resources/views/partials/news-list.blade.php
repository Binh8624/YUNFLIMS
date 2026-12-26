{{-- Danh sách bài: bài đầu hiện lớn, các bài sau chia cột đều nhau. Tham số: $posts, $level, $withLead. --}}
@php
    $items = collect($posts instanceof \Illuminate\Contracts\Pagination\Paginator ? $posts->items() : $posts);
    // Hai bài thì đứng cạnh nhau cho cân; còn lại bài đầu là bài lớn.
    $showLead = ($withLead ?? true) && $items->count() !== 2;
    $rest = $showLead ? $items->slice(1) : $items;
@endphp
@if ($showLead && $items->isNotEmpty())
    @include('partials.news-card', ['post' => $items->first(), 'level' => $level ?? 'h2', 'lead' => true])
@endif
@if ($rest->isNotEmpty())
    <div class="news-grid{{ in_array($rest->count(), [1, 2, 4], true) ? ' is-two' : '' }}">
        @foreach ($rest as $item)
            @include('partials.news-card', ['post' => $item, 'level' => $level ?? 'h2', 'lead' => false])
        @endforeach
    </div>
@endif
