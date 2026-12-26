@extends('layouts.manage')

@section('title', ($post->exists ? 'Sửa bài' : 'Đăng bài mới').' - YUNFLIMS')

@section('content')
@php($imageUrl = $post->imageUrl())
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h2 mb-0">{{ $post->exists ? 'Sửa bài' : 'Đăng bài mới' }}</h1>
        <div class="d-flex flex-wrap gap-2">
            @if ($post->exists)<a href="{{ route('news.show', $post) }}" class="btn btn-outline-light" target="_blank" rel="noopener">Xem bài đã lưu</a>@endif
            <a href="{{ route('admin.news-posts.index') }}" class="btn btn-outline-light">Quay lại danh sách</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ $post->exists ? route('admin.news-posts.update', $post) : route('admin.news-posts.store') }}" class="news-form" data-news-form>
        @csrf
        @if ($post->exists) @method('PUT') @endif

        <div class="news-form-main cinema-panel p-4">
            <div class="mb-4">
                <label for="news-title" class="form-label">Tiêu đề *</label>
                <input id="news-title" name="title" class="form-control form-control-lg" maxlength="150" value="{{ old('title', $post->title) }}" required>
                <div class="form-text" data-count-for="title"></div>
            </div>
            <div class="mb-4">
                <label for="news-summary" class="form-label">Tóm tắt *</label>
                <textarea id="news-summary" name="summary" class="form-control" rows="3" maxlength="300" required>{{ old('summary', $post->summary) }}</textarea>
                <div class="form-text">Một hai câu, hiện trên thẻ ở trang chủ. <span data-count-for="summary"></span></div>
            </div>
            <div class="mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
                    <label for="news-content" class="form-label mb-0">Nội dung *</label>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-light" data-insert="# "><i class="bi bi-fonts me-1" aria-hidden="true"></i>Tiêu đề nhỏ</button>
                        <button type="button" class="btn btn-sm btn-outline-light" data-insert="- "><i class="bi bi-list-ul me-1" aria-hidden="true"></i>Danh sách</button>
                    </div>
                </div>
                <textarea id="news-content" name="content" class="form-control" rows="14" maxlength="20000" required>{{ old('content', $post->content) }}</textarea>
                <div class="form-text">Để trống một dòng khi muốn sang đoạn mới. Dòng có dấu # ở đầu là tiêu đề nhỏ, dấu - ở đầu là danh sách.</div>
            </div>
            <div>
                <span class="form-label d-block">Ảnh của bài</span>
                {{-- Ô chọn tệp của trình duyệt có thể hiện chữ tiếng Anh, nên dùng nút riêng. --}}
                <div class="news-file">
                    <input id="news-image" type="file" name="image" class="visually-hidden" accept="image/jpeg,image/png,image/webp">
                    <label for="news-image" class="btn btn-outline-light"><i class="bi bi-image me-2" aria-hidden="true"></i>Chọn ảnh từ máy</label>
                    <span data-file-name>{{ $imageUrl ? 'Đang dùng ảnh đã lưu' : 'Chưa chọn ảnh' }}</span>
                </div>
                <div class="form-text">Nên dùng ảnh ngang, nặng tối đa 5 MB. Không có ảnh thì thẻ hiện hình minh họa có sẵn.</div>
                @if ($imageUrl)
                    <div class="form-check mt-2">
                        <input id="news-remove-image" type="checkbox" name="remove_image" value="1" class="form-check-input" @checked(old('remove_image'))>
                        <label for="news-remove-image" class="form-check-label">Bỏ ảnh đang dùng</label>
                    </div>
                @endif
            </div>
        </div>

        <div class="news-form-side">
            <div class="cinema-panel p-4">
                <div class="mb-3">
                    <label for="news-type" class="form-label">Loại bài *</label>
                    <select id="news-type" name="type" class="form-select">
                        @foreach (\App\Models\NewsPost::typeOptions() as $value => $label)
                            <option value="{{ $value }}" data-icon="{{ (new \App\Models\NewsPost(['type' => $value]))->typeIcon() }}" @selected(old('type', $post->type) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-event-only>
                    <div class="mb-3">
                        <label for="news-starts" class="form-label">Sự kiện bắt đầu</label>
                        <input id="news-starts" type="date" name="event_starts_on" class="form-control" value="{{ old('event_starts_on', $post->event_starts_on?->format('Y-m-d')) }}">
                    </div>
                    <div class="mb-3">
                        <label for="news-ends" class="form-label">Sự kiện kết thúc</label>
                        <input id="news-ends" type="date" name="event_ends_on" class="form-control" value="{{ old('event_ends_on', $post->event_ends_on?->format('Y-m-d')) }}">
                        <div class="form-text">Qua ngày này, bài tự rời trang chủ.</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="news-published" class="form-label">Thời gian đăng</label>
                    <input id="news-published" type="datetime-local" name="published_at" class="form-control" value="{{ old('published_at', $post->published_at?->format('Y-m-d\TH:i')) }}">
                    <div class="form-text">Chọn giờ sau này để hẹn giờ đăng.</div>
                </div>
                <div class="form-check mb-2">
                    <input id="news-visible" type="checkbox" name="is_visible" value="1" class="form-check-input" @checked($errors->any() ? old('is_visible') : $post->is_visible)>
                    <label for="news-visible" class="form-check-label">Cho khách xem</label>
                </div>
                <div class="form-check mb-4">
                    <input id="news-pinned" type="checkbox" name="is_pinned" value="1" class="form-check-input" @checked($errors->any() ? old('is_pinned') : $post->is_pinned)>
                    <label for="news-pinned" class="form-check-label">Ghim lên đầu</label>
                </div>
                <button class="btn btn-red w-100">{{ $post->exists ? 'Lưu thay đổi' : 'Lưu bài' }}</button>
            </div>

            <div data-news-preview>
                <h2 class="h6 mb-2">Khách sẽ thấy thẻ bài như sau</h2>
                <div class="news-card is-{{ $post->type }}">
                    <div class="news-card-photo">
                        <img @if ($imageUrl) src="{{ $imageUrl }}" @endif alt="" data-preview-photo @if (! $imageUrl) hidden @endif>
                        <span class="news-art" data-preview-art @if ($imageUrl) hidden @endif><i class="bi {{ $post->typeIcon() }}" data-preview-icon></i></span>
                    </div>
                    <div class="news-card-copy">
                        <p class="news-meta"><span class="news-type" data-preview-type>{{ $post->typeLabel() }}</span></p>
                        <p class="news-card-title" data-preview-title>{{ $post->title }}</p>
                        <p class="news-card-summary" data-preview-summary>{{ $post->summary }}</p>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
