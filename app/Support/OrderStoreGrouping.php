<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Collection;

final class OrderStoreGrouping
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function groupedStores(Order $order, bool $detailed = false): Collection
    {
        return $order->orderDetails->groupBy('store_id')->map(function ($details) use ($detailed) {
            $store = $details->first()->store;

            return [
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'store_type' => $store->store_type,
                    'logo' => $detailed && $store->logo ? MediaUrl::fromKey($store->logo) : null,
                ],
                'items' => $details->map(function ($detail) use ($detailed) {
                    $productPayload = [
                        'id' => $detail->product->id,
                        'name' => $detail->product_name,
                        'sku' => $detail->product_sku,
                        'type' => $detail->product->type ?? null,
                    ];

                    if ($detailed) {
                        $productPayload['images'] = $detail->product->images
                            ? array_map(fn ($image) => MediaUrl::fromKey($image), $detail->product->images)
                            : [];
                    }

                    return [
                        'id' => $detail->id,
                        'product' => $productPayload,
                        'quantity' => $detail->quantity,
                        'product_unit' => [
                            'id' => $detail->product_unit_id,
                            'label' => $detail->unit_label,
                            'conversion_factor' => (int) ($detail->conversion_factor ?? 1),
                        ],
                        'unit_price' => (float) $detail->unit_price,
                        'subtotal' => (float) $detail->subtotal,
                    ];
                }),
                'store_subtotal' => (float) $details->sum('subtotal'),
            ];
        })->values();
    }
}
