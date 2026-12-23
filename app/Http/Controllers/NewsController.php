<?php

namespace App\Http\Controllers;

use App\Models\NewsPost;
use App\Models\Promotion;
use Illuminate\Http\Request;

/** Trang "Tin tức & ưu đãi" của khách. */
class NewsController extends Controller
{
    public function index()
    {
        return view('news.index', [
            'posts' => NewsPost::published()->newestFirst()->paginate(9),
            // Chỉ các mã giảm giá chung (không gồm mã riêng khách đổi điểm hoặc quà sinh nhật).
            'promotions' => Promotion::openToEveryone()->with(['movie:id,title', 'product:id,name'])->get(),
            'tiers' => collect(config('loyalty.tiers', []))->map(fn ($tier) => $tier['label'] ?? '')->all(),
        ]);
    }

    public function show(Request $request, NewsPost $newsPost)
    {
        // Bài đang ẩn hoặc hẹn giờ: chỉ người đăng bài xem trước được.
        abort_unless($newsPost->isPublished() || $request->user()?->can('manage-content'), 404);

        return view('news.show', [
            'post' => $newsPost,
            'others' => NewsPost::published()->current()->whereKeyNot($newsPost->id)->newestFirst()->limit(3)->get(),
        ]);
    }
}
