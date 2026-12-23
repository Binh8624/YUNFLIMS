<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Một bài tin tức, sự kiện hoặc thông báo của rạp. */
class NewsPost extends Model
{
    public const TYPE_NEWS = 'news';

    public const TYPE_EVENT = 'event';

    public const TYPE_NOTICE = 'notice';

    protected $fillable = [
        'type',
        'title',
        'summary',
        'content',
        'image',
        'event_starts_on',
        'event_ends_on',
        'is_pinned',
        'is_visible',
        'published_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'event_starts_on' => 'date',
            'event_ends_on' => 'date',
            'is_pinned' => 'boolean',
            'is_visible' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public static function typeOptions(): array
    {
        return [
            self::TYPE_NEWS => 'Tin tức',
            self::TYPE_EVENT => 'Sự kiện',
            self::TYPE_NOTICE => 'Thông báo',
        ];
    }

    /** Bài khách xem được: không bị ẩn và đã tới giờ đăng. */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_visible', true)->where('published_at', '<=', now());
    }

    /** Bài còn hợp để giới thiệu ở trang chủ: bỏ các sự kiện đã kết thúc. */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereNull('event_ends_on')
            ->orWhere('event_ends_on', '>=', today()->toDateString()));
    }

    /** Bài ghim đứng trước, sau đó bài mới đứng trước. */
    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('is_pinned')->orderByDesc('published_at')->orderByDesc('id');
    }

    public function isPublished(): bool
    {
        return $this->is_visible && $this->published_at->lte(now());
    }

    public function typeLabel(): string
    {
        return self::typeOptions()[$this->type] ?? 'Tin tức';
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->is_visible => 'Đang ẩn',
            $this->published_at->isFuture() => 'Hẹn giờ đăng',
            default => 'Đang hiện',
        };
    }

    /** Sự kiện ghi ngày diễn ra, các bài khác ghi ngày đăng. */
    public function dateLabel(): string
    {
        $start = $this->event_starts_on;
        $end = $this->event_ends_on;

        return match (true) {
            $start && $end && ! $start->isSameDay($end) => 'Từ '.$start->format('d/m').' đến '.$end->format('d/m/Y'),
            $start !== null => 'Ngày '.$start->format('d/m/Y'),
            $end !== null => 'Đến hết '.$end->format('d/m/Y'),
            default => $this->published_at->format('d/m/Y'),
        };
    }

    public function imageUrl(): ?string
    {
        return $this->image && Storage::disk('public')->exists($this->image)
            ? asset('storage/'.$this->image)
            : null;
    }

    /** Các đoạn văn của bài: cách nhau một dòng trống. */
    public function paragraphs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R{2,}/u', (string) $this->content))));
    }
}
