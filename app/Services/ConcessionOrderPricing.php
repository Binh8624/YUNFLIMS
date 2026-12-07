<?php

namespace App\Services;

use App\Models\ConcessionOrder;
use App\Models\ConcessionOrderItem;
use App\Models\ConcessionProduct;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ConcessionOrderPricing
{
    public function pricedItems(Collection $quantities): array
    {
        $products = ConcessionProduct::query()
            ->whereIn('id', $quantities->keys())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($products->count() !== $quantities->count()) {
            throw ValidationException::withMessages([
                'items' => 'Một hoặc nhiều sản phẩm không còn tồn tại.',
            ]);
        }

        $items = [];
        foreach ($quantities as $productId => $quantity) {
            $product = $products->get($productId);
            if (! $product->is_active) {
                throw ValidationException::withMessages([
                    'items' => "Sản phẩm {$product->name} hiện đã ngừng kinh doanh.",
                ]);
            }

            $unitPriceCents = (int) round((float) $product->price * 100);
            $lineTotalCents = $unitPriceCents * $quantity;
            $items[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
                'line_total' => number_format($lineTotalCents / 100, 2, '.', ''),
                'line_total_cents' => $lineTotalCents,
            ];
        }

        return $items;
    }

    public function totalAmount(array $items): string
    {
        $totalCents = array_sum(array_column($items, 'line_total_cents'));

        return number_format($totalCents / 100, 2, '.', '');
    }

    public function persistItems(ConcessionOrder $order, array $items): void
    {
        $order->items()->delete();
        foreach ($items as $item) {
            unset($item['line_total_cents']);
            ConcessionOrderItem::create([
                ...$item,
                'concession_order_id' => $order->id,
            ]);
        }
    }
}
