<?php

namespace App\Http\Controllers;

use App\Models\NewsPost;
use App\Models\Promotion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Trang "Tin tức & ưu đãi" của khách. */
class NewsController extends Controller
{
    /** Thẻ "Ưu đãi" không phải một loại bài: nó hiện các mã giảm giá đang chạy. */
    private const TAB_OFFER = 'offer';

    public function index(Request $request)
    {
        $filters = $this->lenientFilters($request, [
            'type' => ['nullable', Rule::in([...array_keys(NewsPost::typeOptions()), self::TAB_OFFER])],
        ]);
        $type = $filters['type'] ?? null;

        $posts = $type === self::TAB_OFFER ? null : NewsPost::published()
            ->when($type, fn ($query) => $query->where('type', $type))
            ->newestFirst()
            ->paginate(10)
            ->withQueryString();
        // Số trang quá lớn (đường dẫn cũ, gõ tay): mở trang cuối thay vì báo "chưa có tin".
        if ($posts?->isEmpty() && $posts->currentPage() > $posts->lastPage()) {
            return redirect()->to($posts->url($posts->lastPage()));
        }

        return view('news.index', [
            'type' => $type,
            'tabs' => [null => 'Tất cả'] + NewsPost::typeOptions() + [self::TAB_OFFER => 'Ưu đãi'],
            'posts' => $posts,
            // Chỉ các mã giảm giá chung (không gồm mã riêng khách đổi điểm hoặc quà sinh nhật).
            'promotions' => in_array($type, [null, self::TAB_OFFER], true)
                ? Promotion::openToEveryone()->with(['movie:id,title', 'product:id,name'])->get()
                : null,
        ]);
    }

    public function show(Request $request, NewsPost $newsPost)
    {
        // Bài đang ẩn hoặc hẹn giờ: chỉ người đăng bài xem trước được.
        abort_unless($newsPost->isPublished() || $request->user()?->can('manage-content'), 404);

        return view('news.show', [
            'post' => $newsPost,
            'others' => NewsPost::published()->current()->whereKeyNot($newsPost->id)->newestFirst()->limit(4)->get(),
        ]);
    }
}
