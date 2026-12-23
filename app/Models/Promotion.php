<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    protected $fillable = [
        'name',
        'code',
        'description',
        'discount_type',
        'discount_value',
        'min_order_amount',
        'max_discount_amount',
        'usage_limit',
        'usage_count',
        'per_user_limit',
        'starts_at',
        'ends_at',
        'applies_to',
        'is_active',
        'created_by',
        'movie_id',
        'concession_product_id',
        'channel',
        'min_member_tier',
        'owner_user_id',
        'source',
    ];

    public const TYPE_PERCENTAGE = 'percentage';

    public const TYPE_FIXED = 'fixed';

    public const CHANNEL_ALL = 'all';

    public const CHANNEL_ONLINE = 'online';

    public const CHANNEL_POS = 'pos';

    public static function typeOptions(): array
    {
        return [self::TYPE_PERCENTAGE => 'Giảm theo %', self::TYPE_FIXED => 'Giảm số tiền'];
    }

    public static function appliesToOptions(): array
    {
        return ['all' => 'Cả vé và đồ ăn', 'ticket' => 'Chỉ tiền vé', 'concession' => 'Chỉ đồ ăn'];
    }

    public static function channelOptions(): array
    {
        return [self::CHANNEL_ALL => 'Website và quầy', self::CHANNEL_ONLINE => 'Chỉ website', self::CHANNEL_POS => 'Chỉ tại quầy'];
    }

    /** Mã chung ai cũng dùng được lúc này, sắp hết hạn đứng trước. */
    public function scopeOpenToEveryone(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereNull('owner_user_id')
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn (Builder $query) => $query->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
            ->orderByRaw('ends_at IS NULL, ends_at');
    }

    public static function normalizeCode(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    public function describeDiscount(): string
    {
        if ($this->discount_type === self::TYPE_PERCENTAGE) {
            $text = 'Giảm '.rtrim(rtrim(number_format((float) $this->discount_value, 2, ',', '.'), '0'), ',').'%';
            if ($this->max_discount_amount) {
                $text .= ' (tối đa '.number_format((float) $this->max_discount_amount, 0, ',', '.').' đ)';
            }

            return $text;
        }

        return 'Giảm '.number_format((float) $this->discount_value, 0, ',', '.').' đ';
    }

    public function remainingUses(): ?int
    {
        return $this->usage_limit === null ? null : max(0, $this->usage_limit - $this->usage_count);
    }

    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ConcessionProduct::class, 'concession_product_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'usage_limit' => 'integer',
            'usage_count' => 'integer',
            'per_user_limit' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
