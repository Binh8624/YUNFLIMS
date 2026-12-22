<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    protected $fillable = [
        'name', 'preset', 'seat_type', 'format_id', 'day_type',
        'time_start', 'time_end', 'amount_type', 'amount',
        'adjustment_type', 'is_special', 'valid_from', 'valid_until',
        'priority', 'is_active',
    ];

    public const PRESET_WEEKEND = 'weekend';

    public const PRESET_HOLIDAY = 'holiday';

    /** Phụ thu cho suất có tích "Suất chiếu đặc biệt" (ra mắt, chiếu sớm...). */
    public const PRESET_SPECIAL = 'special';

    /** Mức phụ thu suất đặc biệt đang bật (null nếu đang tắt), để trang tạo suất nói rõ ô tích làm gì. */
    public static function activeSpecialSurcharge(): ?self
    {
        return self::query()->where('preset', self::PRESET_SPECIAL)->where('is_active', true)->first();
    }

    public function surchargeText(): string
    {
        return $this->adjustment_type === 'increase_percent'
            ? 'tăng '.rtrim(rtrim(number_format((float) $this->amount, 2, ',', '.'), '0'), ',').'%'
            : 'cộng thêm '.number_format((float) $this->amount, 0, ',', '.').' đ mỗi vé';
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_active' => 'boolean',
            'is_special' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    public function format(): BelongsTo
    {
        return $this->belongsTo(Format::class);
    }
}
