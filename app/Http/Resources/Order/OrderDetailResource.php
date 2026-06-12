<?php

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class OrderDetailResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_name' => $this->product_name,
            'product_sku' => $this->product_sku,
            'unit_price' => (float) $this->unit_price,
            'quantity' => $this->quantity,
            'product_unit' => [
                'id' => $this->product_unit_id,
                'label' => $this->unit_label,
                'conversion_factor' => (int) ($this->conversion_factor ?? 1),
            ],
            'subtotal' => (float) $this->subtotal,
            'notes' => $this->notes,
            'product' => $this->when($this->relationLoaded('product'), [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'sku' => $this->product->sku,
                'image' => $this->product->image,
            ]),
            'store' => $this->when($this->relationLoaded('store'), [
                'id' => $this->store->id,
                'name' => $this->store->name,
            ]),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
