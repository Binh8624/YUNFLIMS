@extends('layouts.manage')

@section('title', 'Tin tức & sự kiện - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Tin tức &amp; sự kiện</h1>
            <p class="text-secondary mb-0">Bài đăng ở đây hiện trên trang chủ và trang Tin tức &amp; ưu đãi.</p>
        </div>
        <a href="{{ route('admin.news-posts.create') }}" class="btn btn-red"><i class="bi bi-plus-lg me-2" aria-hidden="true"></i>Đăng bài mới</a>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-5"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Tìm theo tiêu đề" aria-label="Tìm bài theo tiêu đề"></div>
        <div class="col-6 col-md-3">
            <select name="type" class="form-select" aria-label="Lọc loại bài">
                <option value="">Tất cả loại bài</option>
                @foreach (\App\Models\NewsPost::typeOptions() as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="state" class="form-select" aria-label="Lọc trạng thái">
                <option value="">Mọi trạng thái</option>
                @foreach (['shown' => 'Đang hiện', 'scheduled' => 'Hẹn giờ đăng', 'hidden' => 'Đang ẩn'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['state'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-light w-100 h-100">Lọc</button></div>
    </form>

    <div class="table-responsive cinema-panel">
        <table class="table table-cards table-dark table-hover align-middle mb-0">
            <thead><tr><th>Bài</th><th>Loại</th><th>Ngày đăng</th><th class="text-nowrap">Trạng thái</th><th></th></tr></thead>
            <tbody>
            @forelse ($posts as $post)
                <tr>
                    <td>
                        <div class="news-row is-{{ $post->type }}">
                            <span class="news-row-photo" aria-hidden="true">
                                @if ($imageUrl = $post->imageUrl())
                                    <img src="{{ $imageUrl }}" alt="" loading="lazy">
                                @else
                                    <span class="news-art"><i class="bi {{ $post->typeIcon() }}"></i></span>
                                @endif
                            </span>
                            <span class="news-row-title">
                                <a href="{{ route('news.show', $post) }}">{{ $post->title }}</a>
                                @if ($post->is_pinned)<span class="badge badge-soon">Ghim đầu</span>@endif
                            </span>
                        </div>
                    </td>
                    <td>{{ $post->typeLabel() }}@if ($post->event_starts_on || $post->event_ends_on)<div class="small text-secondary">{{ $post->hasEnded() ? 'Đã kết thúc' : $post->dateLabel() }}</div>@endif</td>
                    <td class="small text-nowrap">{{ $post->published_at->format('H:i d/m/Y') }}</td>
                    <td><span class="badge {{ $post->isPublished() ? 'bg-success' : ($post->is_visible ? 'bg-warning text-dark' : 'bg-secondary') }}">{{ $post->statusLabel() }}</span></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-2">
                            <a href="{{ route('admin.news-posts.edit', $post) }}" class="btn btn-sm btn-outline-light">Sửa</a>
                            <form method="POST" action="{{ route('admin.news-posts.toggle', $post) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-light text-nowrap">{{ $post->is_visible ? 'Ẩn' : 'Hiện lại' }}</button>
                            </form>
                            @unless ($post->is_visible)
                                <form method="POST" action="{{ route('admin.news-posts.destroy', $post) }}" onsubmit="return confirm('Xóa hẳn bài này? Xóa rồi không lấy lại được.')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Xóa</button>
                                </form>
                            @endunless
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-secondary py-5">
                    @if (array_filter($filters))
                        Không có bài nào khớp. <a href="{{ route('admin.news-posts.index') }}">Xem tất cả bài</a>
                    @else
                        Chưa có bài nào. <a href="{{ route('admin.news-posts.create') }}">Đăng bài đầu tiên</a>
                    @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $posts->links() }}</div>
</div>
@endsection
