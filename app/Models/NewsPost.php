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

    /** Sức chứa của cột content (kiểu TEXT). */
    public const MAX_CONTENT_BYTES = 65535;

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

    /** Bài ghim đứng trước, sau đó bài mới đứng trước. Sự kiện đã kết thúc thì hết được ghim. */
    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByRaw('CASE WHEN is_pinned = 1 AND (event_ends_on IS NULL OR event_ends_on >= ?) THEN 0 ELSE 1 END', [today()->toDateString()])
            ->orderByDesc('published_at')->orderByDesc('id');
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

    /** Biểu tượng hiện khi bài chưa có ảnh. */
    public function typeIcon(): string
    {
        return match ($this->type) {
            self::TYPE_EVENT => 'bi-calendar-event',
            self::TYPE_NOTICE => 'bi-megaphone',
            default => 'bi-film',
        };
    }

    /** Sự kiện đã qua ngày kết thúc. */
    public function hasEnded(): bool
    {
        return $this->event_ends_on !== null && $this->event_ends_on->lt(today());
    }

    /** Một dòng chữ đã an toàn để in ra trang, đường dẫn https:// trong đó bấm được. */
    public static function lineHtml(string $line): string
    {
        $parts = preg_split('~(https?://[^\s<>"]*[^\s<>".,;:!?)\]}\'])~iu', $line, -1, PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(
            fn (string $part, int $index) => $index % 2 === 0
                ? e($part)
                : '<a href="'.e($part).'" target="_blank" rel="noopener noreferrer">'.e($part).'</a>',
            $parts,
            array_keys($parts)
        ));
    }

    /**
     * Nội dung bài chia thành từng khối để hiển thị, người đăng chỉ cần gõ chữ thường:
     * dòng bắt đầu bằng "# " là tiêu đề nhỏ, các dòng bắt đầu bằng "- " là danh sách, còn lại là đoạn văn.
     *
     * @return array<int, array{type: string, lines: array<int, string>}>
     */
    public function blocks(): array
    {
        $blocks = [];
        $previous = null;
        foreach (preg_split('/\R/u', (string) $this->content) as $line) {
            $line = trim($line);
            if ($line === '') {
                $previous = null;

                continue;
            }
            [$type, $text] = match (true) {
                (bool) preg_match('/^#+\s+(.+)$/u', $line, $match) => ['heading', $match[1]],
                (bool) preg_match('/^[-•]\s+(.+)$/u', $line, $match) => ['list', $match[1]],
                default => ['text', $line],
            };
            if ($type === $previous && $type !== 'heading') {
                $blocks[array_key_last($blocks)]['lines'][] = $text;
            } else {
                $blocks[] = ['type' => $type, 'lines' => [$text]];
            }
            $previous = $type;
        }

        return $blocks;
    }
}
