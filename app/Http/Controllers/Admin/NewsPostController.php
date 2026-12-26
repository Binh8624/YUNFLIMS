<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use App\Rules\CalendarDate;
use App\Services\NewsImages;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Đăng, sửa và ẩn tin tức, sự kiện, thông báo. */
class NewsPostController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(NewsPost::typeOptions()))],
            'state' => ['nullable', 'in:shown,scheduled,hidden'],
        ]);

        $posts = NewsPost::query()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('title', 'like', '%'.addcslashes($search, '\\%_').'%'))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->when(($filters['state'] ?? null) === 'shown', fn ($query) => $query->published())
            ->when(($filters['state'] ?? null) === 'scheduled', fn ($query) => $query->where('is_visible', true)->where('published_at', '>', now()))
            ->when(($filters['state'] ?? null) === 'hidden', fn ($query) => $query->where('is_visible', false))
            ->newestFirst()
            ->paginate(20)
            ->withQueryString();

        return view('admin.news-posts.index', compact('posts', 'filters'));
    }

    public function create()
    {
        return view('admin.news-posts.form', ['post' => new NewsPost([
            'type' => NewsPost::TYPE_NEWS,
            'is_visible' => true,
            'published_at' => now(),
        ])]);
    }

    public function store(Request $request, NewsImages $images)
    {
        $data = $this->validated($request);
        if ($request->hasFile('image')) {
            $data['image'] = $images->store($request->file('image'));
        }
        $data['created_by'] = $request->user()->id;
        $post = NewsPost::create($data);

        return redirect()->route('admin.news-posts.index')->with('success', 'Đã lưu bài "'.$post->title.'". Trạng thái: '.mb_strtolower($post->statusLabel()).'.');
    }

    public function edit(NewsPost $newsPost)
    {
        return view('admin.news-posts.form', ['post' => $newsPost]);
    }

    public function update(Request $request, NewsPost $newsPost, NewsImages $images)
    {
        $data = $this->validated($request);
        $oldImage = $newsPost->image;
        if ($request->hasFile('image')) {
            $data['image'] = $images->store($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $data['image'] = null;
        }
        $newsPost->update($data);
        if (array_key_exists('image', $data)) {
            $images->delete($oldImage);
        }

        return redirect()->route('admin.news-posts.index')->with('success', 'Đã cập nhật bài "'.$newsPost->title.'". Trạng thái: '.mb_strtolower($newsPost->statusLabel()).'.');
    }

    /** Ẩn hoặc hiện lại bài ngay từ danh sách. */
    public function toggle(NewsPost $newsPost)
    {
        $newsPost->update(['is_visible' => ! $newsPost->is_visible]);

        return back()->with('success', ($newsPost->is_visible ? 'Đã hiện lại bài "' : 'Đã ẩn bài "').$newsPost->title.'".');
    }

    /** Chỉ xóa được bài đang ẩn, để không lỡ tay xóa bài khách đang đọc. */
    public function destroy(NewsPost $newsPost, NewsImages $images)
    {
        if ($newsPost->is_visible) {
            return back()->with('error', 'Bài "'.$newsPost->title.'" đang cho khách xem. Bạn bấm Ẩn trước rồi mới xóa được.');
        }
        $newsPost->delete();
        $images->delete($newsPost->image);

        return redirect()->route('admin.news-posts.index')->with('success', 'Đã xóa bài "'.$newsPost->title.'".');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(NewsPost::typeOptions()))],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:300'],
            'content' => ['required', 'string', 'max:20000', function (string $attribute, mixed $value, \Closure $fail) {
                // Biểu tượng cảm xúc chiếm nhiều chỗ hơn chữ thường nên có thể đầy ô lưu dù chưa tới 20.000 ký tự.
                if (strlen((string) $value) > NewsPost::MAX_CONTENT_BYTES) {
                    $fail('Nội dung quá dài so với chỗ lưu. Hãy bớt chữ hoặc bớt biểu tượng cảm xúc.');
                }
            }],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.NewsImages::MAX_KB],
            'event_starts_on' => ['nullable', 'date', new CalendarDate],
            'event_ends_on' => ['nullable', 'date', new CalendarDate, 'after_or_equal:event_starts_on'],
            'published_at' => ['nullable', 'date', new CalendarDate],
        ], [
            'image.mimes' => 'Ảnh phải là tệp JPG, PNG hoặc WEBP.',
            'image.max' => 'Ảnh nặng tối đa 5 MB.',
            'image.uploaded' => 'Ảnh chưa tải lên được, có thể ảnh quá nặng. Bạn thử ảnh nhỏ hơn nhé.',
            'event_ends_on.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
        ], [
            'type' => 'loại bài',
            'title' => 'tiêu đề',
            'summary' => 'tóm tắt',
            'content' => 'nội dung',
            'image' => 'ảnh',
            'event_starts_on' => 'ngày bắt đầu',
            'event_ends_on' => 'ngày kết thúc',
            'published_at' => 'thời gian đăng',
        ]);

        unset($data['image']);
        // Chỉ sự kiện mới có ngày diễn ra.
        if ($data['type'] !== NewsPost::TYPE_EVENT) {
            $data['event_starts_on'] = null;
            $data['event_ends_on'] = null;
        }
        $data['published_at'] ??= now();
        $data['is_visible'] = $request->boolean('is_visible');
        $data['is_pinned'] = $request->boolean('is_pinned');

        return $data;
    }
}
