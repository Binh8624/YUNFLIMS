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
