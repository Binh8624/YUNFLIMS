<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cài đặt giá cho một loại vé đặc biệt (HSSV/U22, trẻ em). */
class TicketTypePrice extends Model
{
    protected $fillable = ['ticket_type', 'is_active', 'adjustment_type', 'amount', 'day_type', 'seat_types'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'amount' => 'decimal:2',
            'seat_types' => 'array',
        ];
    }
}
