<?php

namespace App\Http\Resources\Store;

use App\Http\Resources\ApiJsonResource;
use App\Models\Member;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class ProductResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Member|null $member */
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
            'images' => $this->images ? array_map(fn ($image) => MediaUrl::fromKey($image), $this->images) : [],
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
                    'logo' => MediaUrl::fromKey($this->store->logo),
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
                        'icon' => MediaUrl::fromKey($category->icon),
                    ];
                });
            }),

            // Multi satuan aktif untuk storefront / mobile.
            'units' => $this->when($this->relationLoaded('units'), function () {
                return $this->units
                    ->where('is_active', true)
                    ->values()
                    ->map(function ($unit) {
                        return [
                            'id' => $unit->id,
                            'label' => $unit->label,
                            'unit' => $unit->unit,
                            'conversion_factor' => (int) $unit->conversion_factor,
                            'selling_price' => (float) $unit->selling_price,
                            'member_selling_price' => $unit->member_selling_price !== null
                                ? (float) $unit->member_selling_price
                                : null,
                            'is_default' => (bool) $unit->is_default,
                            'tiers' => $unit->relationLoaded('tiers')
                                ? $unit->tiers->map(fn ($tier) => [
                                    'id' => $tier->id,
                                    'min_quantity' => (int) $tier->min_quantity,
                                    'price' => (float) $tier->price,
                                    'member_price' => $tier->member_price !== null ? (float) $tier->member_price : null,
                                ])->values()
                                : [],
                        ];
                    });
            }),

            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
