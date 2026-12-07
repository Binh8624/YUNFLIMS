<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PricingBasePrice extends Model
{
    protected $fillable = [
        'seat_type',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }
}
