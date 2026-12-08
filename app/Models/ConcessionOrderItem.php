<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;

class ConcessionOrderItem extends Model
{
    protected $fillable = [
        'concession_order_id',
        'product_id',
        'product_name',
        'quantity',
        'unit_price',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ConcessionOrder::class, 'concession_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ConcessionProduct::class, 'product_id');
    }

    /**
     * Tương thích với đoạn mã cũ dùng tên cột concession_product_id.
     */
    protected function concessionProductId(): Attribute
    {
        return Attribute::get(fn () => $this->product_id);
    }
}
