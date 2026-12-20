<?php

declare(strict_types=1);

namespace App\Http\Resources\Pos;

use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use Illuminate\Http\Request;

/**
 * @mixin PosTransaction
 */
class PosPurchaseShowResource extends PosPurchaseListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'subtotal' => (float) $this->subtotal,
            'discount_percentage' => (float) $this->discount_percentage,
            'discount_amount' => (float) $this->discount_amount,
            'tax_amount' => (float) $this->tax_amount,
            'cash_received' => (float) $this->cash_received,
            'change_amount' => (float) $this->change_amount,
            'items' => $this->details
                ->map(fn (PosTransactionDetail $detail): array => [
                    'id' => $detail->id,
                    'product_id' => $detail->product_id,
                    'product_name' => $detail->product_name,
                    'sku' => $detail->sku,
                    'image' => $detail->productWithTrashed?->image_urls[0] ?? null,
                    'unit_label' => $detail->unit_label,
                    'quantity' => (int) $detail->quantity,
                    'unit_price' => (float) $detail->unit_price,
                    'discount_per_item' => (float) $detail->discount_per_item,
                    'subtotal' => (float) $detail->subtotal,
                ])
                ->values()
                ->all(),
        ]);
    }
}
