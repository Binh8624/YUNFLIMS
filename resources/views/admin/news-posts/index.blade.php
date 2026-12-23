@extends('layouts.manage')

@section('title', 'Tin tức & sự kiện - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">Hiện ở trang chủ và trang Tin tức &amp; ưu đãi</span>
            <h1 class="h2 mt-2 mb-0">Tin tức &amp; sự kiện</h1>
        </div>
        <a href="{{ route('admin.news-posts.create') }}" class="btn btn-red">Đăng bài mới</a>
    </div>

    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-5"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Tìm theo tiêu đề" aria-label="Tìm bài theo tiêu đề"></div>
        <div class="col-md-3">
            <select name="type" class="form-select" aria-label="Lọc loại bài">
                <option value="">Tất cả loại bài</option>
                @foreach (\App\Models\NewsPost::typeOptions() as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-outline-light">Lọc</button></div>
    </form>

    <div class="table-responsive cinema-panel">
        <table class="table table-cards table-dark table-hover align-middle mb-0">
            <thead><tr><th>Bài</th><th>Loại</th><th>Ngày đăng</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
            @forelse ($posts as $post)
                <tr>
                    <td>
                        <a href="{{ route('news.show', $post) }}">{{ $post->title }}</a>
                        @if ($post->is_pinned)<span class="badge badge-soon ms-1">Ghim đầu</span>@endif
                    </td>
                    <td>{{ $post->typeLabel() }}@if ($post->type === \App\Models\NewsPost::TYPE_EVENT)<div class="small text-secondary">{{ $post->dateLabel() }}</div>@endif</td>
                    <td class="small">{{ $post->published_at->format('H:i d/m/Y') }}</td>
                    <td><span class="badge {{ $post->isPublished() ? 'bg-success' : 'bg-secondary' }}">{{ $post->statusLabel() }}</span></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-2">
                            <a href="{{ route('admin.news-posts.edit', $post) }}" class="btn btn-sm btn-outline-light">Sửa</a>
                            <form method="POST" action="{{ route('admin.news-posts.toggle', $post) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary">{{ $post->is_visible ? 'Ẩn' : 'Hiện lại' }}</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-secondary py-4">Chưa có bài nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $posts->links() }}</div>
</div>
@endsection
