<?php

namespace App\Http\Controllers;

use App\Support\CatalogCache;
use App\Models\Movie;
use App\Services\Booking\CustomerSchedule;
use App\Services\Booking\MovieSaleStatus;
use App\Support\MovieGenres;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HomeController extends Controller
{
    public function index()
    {
        $publicMovies = fn () => Movie::query()
            ->where('age_rating', '<>', 'C')
            ->whereNotNull('title')
            ->where('title', '<>', '')
            ->whereNotNull('poster')
            ->where('poster', '<>', '');

        $withStats = fn (Builder $query) => $query
            ->with(['formats', 'format'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->withCount([
                'bookings as bookings_count' => fn (Builder $bookings) => $bookings
                    ->where('bookings.status', 'confirmed'),
            ]);

        // Ảnh lớn đầu trang: tối đa 4 phim có ảnh ngang riêng (poster dọc phóng to sẽ mờ),
        // phim admin tích "nổi bật" đứng đầu, sau đó tới phim được đặt/đánh giá nhiều nhất.
        $bannerQuery = $withStats($publicMovies()
            ->whereIn('status', ['now_showing', 'coming_soon'])
            ->whereNotNull('banner_image')
            ->where('banner_image', '<>', ''))
            ->orderByDesc('is_featured')
            ->orderByRaw("status = 'now_showing' DESC")
            ->orderByDesc('bookings_count')
            ->orderByDesc('reviews_avg_rating')
            ->orderByDesc('created_at');
        $bannerMovies = $bannerQuery->limit(4)->get();

        // Chưa phim nào có ảnh ngang: vẫn giới thiệu phim nhưng chỉ với poster rõ nét trên nền tối.
        if ($bannerMovies->isEmpty()) {
            $bannerMovies = $withStats($publicMovies()->whereIn('status', ['now_showing', 'coming_soon']))
                ->orderByDesc('is_featured')
                ->orderByDesc('bookings_count')
                ->orderByDesc('created_at')
                ->limit(4)
                ->get();
        }

        // Phim đang mở bán vé đứng trước, để khách không phải bấm thử từng phim.
        $nowShowing = $withStats($publicMovies()->where('status', 'now_showing'))
            ->when(MovieSaleStatus::nextShowtimes()->isNotEmpty(), fn (Builder $query) => $query->orderByRaw(self::onSaleFirst()))
            ->orderByDesc('bookings_count')
            ->orderByDesc('reviews_avg_rating')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $comingSoon = $withStats($publicMovies()->where('status', 'coming_soon'))
            ->orderByRaw('release_date IS NULL')
            ->orderBy('release_date')
            ->latest()
            ->limit(5)
            ->get();

        // Thanh "Đặt vé nhanh": chỉ liệt kê phim đang có suất mở bán.
        $quickMovies = Movie::query()
            ->whereIn('id', CustomerSchedule::query()->select('movie_id'))
            ->orderBy('title')
            ->get(['id', 'title']);

        // Giờ chiếu của ngày gần nhất, bấm vào là tới thẳng trang chọn ghế.
        $movieShowtimes = CustomerSchedule::nearestDay(
            $bannerMovies->concat($nowShowing)->pluck('id')->unique()->values()
        );

        return view('home', compact('bannerMovies', 'nowShowing', 'comingSoon', 'quickMovies', 'movieShowtimes'));
    }

    /** Câu sắp xếp đưa phim đang bán vé lên trước. */
    private static function onSaleFirst(): string
    {
        return 'movies.id IN ('.MovieSaleStatus::nextShowtimes()->keys()->map(fn ($id) => (int) $id)->implode(',').') DESC';
    }

    public function movies(Request $request)
    {
        $publicMovies = Movie::query()
            ->whereIn('status', ['now_showing', 'coming_soon'])
            ->where('age_rating', '<>', 'C');

        $genres = CatalogCache::remember('public-genres', fn () => MovieGenres::options(
            (clone $publicMovies)->pluck('genre')
        ));

        $ageRatings = (clone $publicMovies)
            ->where('age_rating_verified', true)
            ->whereNotNull('age_rating')
            ->where('age_rating', '<>', '')
            ->distinct()
            ->orderBy('age_rating')
            ->pluck('age_rating');

        $filters = $this->lenientFilters($request, [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:now_showing,coming_soon'],
            'genre' => ['nullable', 'string', Rule::in($genres)],
            'age_rating' => ['nullable', 'string', Rule::in($ageRatings->all())],
            'sort' => ['nullable', 'in:newest,popular,rated,title'],
        ]);

        $query = (clone $publicMovies)
            ->with(['formats', 'format'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->withCount([
                'bookings as bookings_count' => fn (Builder $bookings) => $bookings
                    ->where('bookings.status', 'confirmed'),
            ]);

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where('title', 'like', "%{$search}%");
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['genre'])) {
            MovieGenres::applyFilter($query, $filters['genre']);
        }

        if (! empty($filters['age_rating'])) {
            $query->where('age_rating_verified', true)
                ->where('age_rating', $filters['age_rating']);
        }

        match ($filters['sort'] ?? 'newest') {
            'popular' => $query->orderByDesc('bookings_count'),
            'rated' => $query->orderByDesc('reviews_avg_rating'),
            'title' => $query->orderBy('title'),
            default => $query->orderByDesc('created_at'),
        };

        $movies = $query->paginate(12)->withQueryString();

        return view('movies.index', compact(
            'movies',
            'genres',
            'ageRatings'
        ));
    }

    public function suggestions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $search = trim($validated['search']);

        $titles = Movie::query()
            ->whereIn('status', ['now_showing', 'coming_soon'])
            ->where('age_rating', '<>', 'C')
            ->where('title', 'like', "%{$search}%")
            ->orderBy('title')
            ->limit(8)
            ->pluck('title');

        return response()->json($titles);
    }

    public function show(Request $request, Movie $movie)
    {
        abort_if(
            $movie->status === 'inactive' || $movie->age_rating === 'C',
            404
        );

        $validated = $this->lenientFilters($request, [
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $date = $validated['date'] ?? null;

        // Thông tin phim và các định dạng được hỗ trợ.
        $movie->load('formats');

        // Thống kê đánh giá.
        $movie->loadCount('reviews')
            ->loadAvg('reviews', 'rating');

        // Số đánh giá theo từng mức sao (5 → 1) để vẽ thanh tỷ lệ.
        $ratingCounts = $movie->reviews()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');
        $ratingBreakdown = collect([5, 4, 3, 2, 1])->map(fn (int $star) => [
            'star' => $star,
            'count' => (int) ($ratingCounts[$star] ?? 0),
            'percent' => $movie->reviews_count > 0 ? round(((int) ($ratingCounts[$star] ?? 0)) * 100 / $movie->reviews_count) : 0,
        ]);

        // Danh sách đánh giá có phân trang.
        $reviews = $movie->reviews()
            ->with('user')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        // Lịch chiếu 7 ngày tới của phim này, chia theo ngày rồi theo rạp, để khách chọn giờ ngay trên trang phim.
        $upcomingShowtimes = $movie->status === 'now_showing' || $movie->status === 'coming_soon'
            ? CustomerSchedule::query(['movie_id' => $movie->getKey()])
                ->where('starts_at', '<', now()->addDays(6)->endOfDay())
                ->with([
                    'room.cinema',
                    'room' => fn ($room) => $room->withCount([
                        'seats as active_seats_count' => fn ($seats) => $seats->where('is_active', true),
                    ]),
                    'format',
                ])
                ->withCount([
                    'bookingSeats as unavailable_seats_count' => fn ($bookingSeats) => $bookingSeats
                        ->whereNull('released_at')
                        ->whereHas('booking', fn ($booking) => $booking->occupyingSeats()),
                ])
                ->orderBy('starts_at')
                ->get()
            : collect();
        $showtimesByDate = $upcomingShowtimes->groupBy(fn ($showtime) => $showtime->starts_at->toDateString());
        $scheduleDays = collect(range(0, 6))->map(function (int $offset) use ($showtimesByDate) {
            $day = now()->startOfDay()->addDays($offset)->locale('vi');
            $showtimes = $showtimesByDate->get($day->toDateString(), collect());

            return [
                'date' => $day,
                'key' => $day->toDateString(),
                'label' => match ($offset) {
                    0 => 'Hôm nay',
                    1 => 'Ngày mai',
                    default => \Illuminate\Support\Str::ucfirst($day->isoFormat('dddd')),
                },
                'cinemas' => $showtimes->groupBy(fn ($showtime) => $showtime->room->cinema_id),
                'count' => $showtimes->count(),
            ];
        });
        $firstScheduleDay = $date && $scheduleDays->firstWhere('key', $date)
            ? $date
            : ($scheduleDays->firstWhere(fn ($day) => $day['count'] > 0)['key'] ?? $scheduleDays->first()['key']);

        // Thể loại dùng để tìm phim liên quan.
        $relatedGenre = $movie->genre_labels[0] ?? null;

        $relatedMovies = Movie::query()
            ->with(['formats', 'format'])
            ->where('id', '<>', $movie->getKey())
            ->whereIn('status', ['now_showing', 'coming_soon'])
            ->where('age_rating', '<>', 'C')
            ->when(
                $relatedGenre !== null,
                fn (Builder $query) => MovieGenres::applyFilter(
                    $query,
                    $relatedGenre
                )
            )
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when(MovieSaleStatus::nextShowtimes()->isNotEmpty(), fn (Builder $query) => $query->orderByRaw(self::onSaleFirst()))
            ->latest()
            ->limit(4)
            ->get();

        // Đánh giá hiện tại của khách hàng.
        $myReview = auth()->check()
            ? $movie->reviews()
                ->where('user_id', auth()->id())
                ->first()
            : null;

        // Chỉ khách đã thanh toán và sử dụng vé của phim này
        // mới được phép gửi hoặc cập nhật đánh giá.
        $canReview = auth()->check()
    && $movie->status !== 'inactive'
    && $movie->bookings()
        ->where('bookings.user_id', auth()->id())
        ->where('bookings.status', 'confirmed')
        ->where('bookings.payment_status', 'paid')
        ->whereIn('bookings.ticket_status', ['used', 'partial'])
        ->exists();

        return view('movies.show', compact(
            'movie',
            'relatedMovies',
            'myReview',
            'relatedGenre',
            'date',
            'reviews',
            'canReview',
            'ratingBreakdown',
            'scheduleDays',
            'firstScheduleDay'
        ));
    }
}
