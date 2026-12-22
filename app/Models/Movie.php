<?php

namespace App\Models;

use App\Support\MovieGenres;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Movie extends Model
{
    /** Thời lượng hợp lệ (phút): chặn phim 1 phút làm lịch tự động sinh hàng trăm suất một ngày. */
    public const MIN_DURATION = 20;

    public const MAX_DURATION = 400;

    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\CatalogCache::flush());
        static::deleted(fn () => \App\Support\CatalogCache::flush());
    }

    protected $attributes = [
        'age_rating_verified' => false,
        'is_featured' => false,
        'is_dubbed' => false,
    ];

    protected $fillable = [
        'title',
        'slug',
        'genre',
        'duration',
        'label',
        'poster',
        'banner_image',
        'gallery',
        'description',
        'status',
        'trailer_url',
        'age_rating',
        'age_rating_verified',
        'is_featured',
        'format_id',
        'release_date',
        'country',
        'director',
        'cast_members',
        'original_language',
        'subtitle_languages',
        'is_dubbed',
    ];

    protected function casts(): array
    {
        return [
            'age_rating_verified' => 'boolean',
            'is_featured' => 'boolean',
            'is_dubbed' => 'boolean',
            'release_date' => 'date',
            'gallery' => 'array',
        ];
    }

    public function getGenreLabelsAttribute(): array
    {
        return MovieGenres::split($this->genre);
    }

    public function ageRatingLabel(): string
    {
        return $this->age_rating_verified
            ? (string) $this->age_rating
            : 'Chưa xác nhận';
    }

    /**
     * Giải thích ký hiệu độ tuổi bằng lời cho khách: "Mọi lứa tuổi", "Từ 13 tuổi"...
     */
    public function ageRatingDescription(): ?string
    {
        if (! $this->age_rating_verified) {
            return null;
        }

        return match ((string) $this->age_rating) {
            'P' => 'Mọi lứa tuổi',
            'K' => 'Dưới 13 tuổi cần người lớn đi cùng',
            'T13' => 'Từ 13 tuổi',
            'T16' => 'Từ 16 tuổi',
            'T18' => 'Từ 18 tuổi',
            default => null,
        };
    }

    /**
     * Ký hiệu kèm lời giải thích, ví dụ "P · Mọi lứa tuổi".
     */
    public function ageRatingFullLabel(): string
    {
        $description = $this->ageRatingDescription();

        return $description
            ? $this->ageRatingLabel().' · '.$description
            : ($this->age_rating_verified ? $this->ageRatingLabel() : 'Chưa xác nhận độ tuổi');
    }

    /**
     * Nhãn trạng thái ngắn cho poster: "Đang chiếu" / "Sắp chiếu".
     */
    public function statusLabel(): string
    {
        return $this->status === 'coming_soon' ? 'Sắp chiếu' : 'Đang chiếu';
    }

    /**
     * Nhãn nổi bật do quản trị đặt ("BOM TẤN", "ĐÁNG XEM"...). Bỏ các nhãn chung chung
     * như "PHIM RẠP" vì phim nào ở rạp cũng vậy, khách không được thêm thông tin gì.
     */
    public function highlightLabel(): ?string
    {
        $label = trim((string) $this->label);
        $generic = ['', 'PHIM', 'PHIM RẠP', 'PHIM MỚI', 'ĐANG CHIẾU', 'SẮP CHIẾU'];

        return in_array(mb_strtoupper($label), $generic, true) ? null : mb_strtoupper($label);
    }

    /**
     * Địa chỉ nhúng đoạn giới thiệu phim để mở trong khung nổi trên trang.
     * Chỉ hỗ trợ YouTube (dùng tên miền youtube-nocookie để không gắn theo dõi);
     * đường dẫn khác trả về null và giao diện sẽ mở ở thẻ mới như trước.
     */
    public function trailerEmbedUrl(): ?string
    {
        $url = trim((string) $this->trailer_url);
        if ($url === '') {
            return null;
        }

        $patterns = [
            '~^https?://(?:www\.|m\.)?youtube\.com/watch\?(?:.*&)?v=([A-Za-z0-9_-]{11})~',
            '~^https?://(?:www\.)?youtube(?:-nocookie)?\.com/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})~',
            '~^https?://youtu\.be/([A-Za-z0-9_-]{11})~',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $matches) === 1) {
                return 'https://www.youtube-nocookie.com/embed/'.$matches[1].'?autoplay=1&rel=0';
            }
        }

        return null;
    }

    /**
     * Ngày khởi chiếu cho khách, ví dụ "Khởi chiếu 20/12/2026".
     */
    public function releaseDateLabel(): string
    {
        return $this->release_date
            ? 'Khởi chiếu '.$this->release_date->format('d/m/Y')
            : 'Ngày khởi chiếu đang cập nhật';
    }

    /** Ảnh bìa để hiện trên web: bản lưu trên máy chủ nếu có, không thì ảnh gốc. */
    public function posterUrl(int $width = 500): string
    {
        return \App\Services\MovieImages::url($this->poster, $width) ?? asset('images/chua-co-anh.svg');
    }

    public function bannerUrl(int $width = 2048): ?string
    {
        return \App\Services\MovieImages::url($this->banner_image, $width);
    }

    /** Suất gần nhất khách đặt được; null nếu phim chưa mở bán vé. */
    public function nextShowtimeAt(): ?\Illuminate\Support\Carbon
    {
        return \App\Services\Booking\MovieSaleStatus::nextFor($this);
    }

    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }

    public function formats(): BelongsToMany
    {
        return $this->belongsToMany(Format::class, 'movie_format');
    }

    public function format(): BelongsTo
    {
        return $this->belongsTo(Format::class);
    }

    /**
     * Dùng bên trong whereHas từ bảng showtimes: chỉ giữ bản ghi hỗ trợ định dạng của suất chiếu.
     */
    public function scopeSupportsShowtimeFormat(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn ($query) => $query
            ->whereColumn('movies.format_id', 'showtimes.format_id')
            ->orWhereExists(fn ($pivot) => $pivot
                ->selectRaw('1')
                ->from('movie_format')
                ->whereColumn('movie_format.movie_id', 'movies.id')
                ->whereColumn('movie_format.format_id', 'showtimes.format_id')));
    }

    /**
     * Mọi định dạng phim hỗ trợ: danh sách nhiều định dạng (bảng pivot) cộng với
     * định dạng chính format_id (dữ liệu cũ có thể chỉ có cột này).
     *
     * @return array<int, int>
     */
    public function supportedFormatIds(): array
    {
        $ids = $this->relationLoaded('formats')
            ? $this->formats->pluck('id')
            : $this->formats()->pluck('formats.id');

        return $ids->push($this->format_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function bookings(): HasManyThrough
    {
        return $this->hasManyThrough(
            Booking::class,
            Showtime::class,
            'movie_id',
            'showtime_id',
            'id',
            'id'
        );
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'movie_favorites')
            ->withTimestamps();
    }

    public function isFavoritedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->favoritedBy()
            ->whereKey($user->getKey())
            ->exists();
    }
}