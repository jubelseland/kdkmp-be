<?php

namespace App\Http\Resources\Store;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var \App\Models\Member|null $member */
        $member = $request->attributes->get('member');
        $effectiveSellingPrice = method_exists($this->resource, 'effectiveSellingPriceForMember')
            ? $this->resource->effectiveSellingPriceForMember($member?->id)
            : (float) $this->selling_price;

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'purchase_price' => $this->when($this->purchase_price !== null, (float) $this->purchase_price),
            // Untuk client anggota (mobile), kembalikan harga efektif agar frontend tidak perlu kondisi.
            // Jika tidak ada konteks anggota, otomatis fallback ke harga normal.
            'selling_price' => (float) $effectiveSellingPrice,
            'member_selling_price' => $this->when(
                $this->member_selling_price !== null,
                (float) $this->member_selling_price
            ),
            'unit' => $this->unit,
            'stock_quantity' => $this->stock_quantity,
            'weight' => $this->weight ? (float) $this->weight : null,
            'requires_prescription' => $this->requires_prescription,
            'expiry_date' => $this->expiry_date?->format('Y-m-d'),
            'images' => $this->images ? array_map(function ($image) {
                return asset('storage/'.$image);
            }, $this->images) : [],
            'type' => $this->type,
            'is_featured' => $this->is_featured,
            'is_active' => $this->is_active,

            // Include store if loaded
            'store' => $this->when($this->relationLoaded('store'), function () {
                return [
                    'id' => $this->store->id,
                    'name' => $this->store->name,
                    'slug' => $this->store->slug,
                    'store_type' => $this->store->store_type,
                    'description' => $this->when($this->store->description, $this->store->description),
                    'logo' => $this->store->logo ? asset('storage/'.$this->store->logo) : null,
                    'address' => $this->when($this->store->address, $this->store->address),
                    'phone' => $this->when($this->store->phone, $this->store->phone),
                ];
            }),

            // Include categories if loaded
            'categories' => $this->when($this->relationLoaded('categories'), function () {
                return $this->categories->map(function ($category) {
                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                        'slug' => $category->slug,
                        'type' => $category->type,
                        'description' => $category->description,
                        'icon' => $category->icon ? asset('storage/'.$category->icon) : null,
                    ];
                });
            }),

            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
