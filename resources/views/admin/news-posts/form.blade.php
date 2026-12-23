@extends('layouts.manage')

@section('title', ($post->exists ? 'Sửa bài' : 'Đăng bài mới').' - YUNFLIMS')

@section('content')
<div class="container py-5 ys-page-wide">
    <div class="mb-4">
        <span class="hero-kicker">Tin tức &amp; sự kiện</span>
        <h1 class="h2 mt-2">{{ $post->exists ? 'Sửa bài' : 'Đăng bài mới' }}</h1>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ $post->exists ? route('admin.news-posts.update', $post) : route('admin.news-posts.store') }}" class="cinema-panel p-4">
        @csrf
        @if ($post->exists) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-md-4">
                <label for="news-type" class="form-label">Loại bài *</label>
                <select id="news-type" name="type" class="form-select">
                    @foreach (\App\Models\NewsPost::typeOptions() as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', $post->type) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-8">
                <label for="news-title" class="form-label">Tiêu đề *</label>
                <input id="news-title" name="title" class="form-control" maxlength="150" value="{{ old('title', $post->title) }}" required>
            </div>
            <div class="col-12">
                <label for="news-summary" class="form-label">Tóm tắt *</label>
                <textarea id="news-summary" name="summary" class="form-control" rows="2" maxlength="300" required>{{ old('summary', $post->summary) }}</textarea>
                <div class="form-text">Một hai câu, hiện trên thẻ ở trang chủ.</div>
            </div>
            <div class="col-12">
                <label for="news-content" class="form-label">Nội dung *</label>
                <textarea id="news-content" name="content" class="form-control" rows="10" maxlength="20000" required>{{ old('content', $post->content) }}</textarea>
                <div class="form-text">Để trống một dòng khi muốn sang đoạn mới.</div>
            </div>
            <div class="col-12">
                <label for="news-image" class="form-label">Ảnh</label>
                <input id="news-image" type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                <div class="form-text">Ảnh ngang là đẹp nhất, tối đa 5 MB. Không có ảnh thì thẻ hiện hình minh họa có sẵn.</div>
                @if ($imageUrl = $post->imageUrl())
                    <img src="{{ $imageUrl }}" alt="Ảnh hiện tại" class="news-form-photo">
                    <div class="form-check">
                        <input id="news-remove-image" type="checkbox" name="remove_image" value="1" class="form-check-input" @checked(old('remove_image'))>
                        <label for="news-remove-image" class="form-check-label">Bỏ ảnh này</label>
                    </div>
                @endif
            </div>
            <div class="col-md-4">
                <label for="news-starts" class="form-label">Sự kiện bắt đầu</label>
                <input id="news-starts" type="date" name="event_starts_on" class="form-control" value="{{ old('event_starts_on', $post->event_starts_on?->format('Y-m-d')) }}">
                <div class="form-text">Chỉ dùng cho loại bài Sự kiện.</div>
            </div>
            <div class="col-md-4">
                <label for="news-ends" class="form-label">Sự kiện kết thúc</label>
                <input id="news-ends" type="date" name="event_ends_on" class="form-control" value="{{ old('event_ends_on', $post->event_ends_on?->format('Y-m-d')) }}">
                <div class="form-text">Qua ngày này, bài tự rời trang chủ.</div>
            </div>
            <div class="col-md-4">
                <label for="news-published" class="form-label">Thời gian đăng</label>
                <input id="news-published" type="datetime-local" name="published_at" class="form-control" value="{{ old('published_at', $post->published_at?->format('Y-m-d\TH:i')) }}">
                <div class="form-text">Chọn giờ sau này để hẹn giờ đăng.</div>
            </div>
            <div class="col-12 d-flex flex-wrap gap-4">
                <div class="form-check">
                    <input id="news-visible" type="checkbox" name="is_visible" value="1" class="form-check-input" @checked($errors->any() ? old('is_visible') : $post->is_visible)>
                    <label for="news-visible" class="form-check-label">Cho khách xem</label>
                </div>
                <div class="form-check">
                    <input id="news-pinned" type="checkbox" name="is_pinned" value="1" class="form-check-input" @checked($errors->any() ? old('is_pinned') : $post->is_pinned)>
                    <label for="news-pinned" class="form-check-label">Ghim lên đầu</label>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 mt-4">
            <button class="btn btn-red">{{ $post->exists ? 'Lưu thay đổi' : 'Lưu bài' }}</button>
            <a href="{{ route('admin.news-posts.index') }}" class="btn btn-outline-light">Quay lại</a>
        </div>
    </form>
</div>
@endsection
