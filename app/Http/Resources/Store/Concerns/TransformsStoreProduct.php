<?php

declare(strict_types=1);

namespace App\Http\Resources\Store\Concerns;

use App\Models\Member;
use App\Models\ProductFavorite;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

trait TransformsStoreProduct
{
    /**
     * @return array<string, mixed>
     */
    protected function transformStoreProduct(Request $request): array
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
            'is_favorited' => $this->isFavoritedBy($request),
            'store' => $this->whenLoaded('store', fn () => [
                'id' => $this->store->id,
                'name' => $this->store->name,
                'slug' => $this->store->slug,
                'store_type' => $this->store->store_type,
                'description' => $this->when($this->store->description, $this->store->description),
                'logo' => MediaUrl::fromKey($this->store->logo),
                'address' => $this->when($this->store->address, $this->store->address),
                'phone' => $this->when($this->store->phone, $this->store->phone),
            ]),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'type' => $category->type,
                    'description' => $category->description,
                    'icon' => MediaUrl::fromKey($category->icon),
                ];
            })),
            'units' => $this->whenLoaded('units', fn () => $this->units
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
                })),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Apakah produk ini favorit akun yang sedang login (satu query per request, bukan per produk).
     */
    protected function isFavoritedBy(Request $request): bool
    {
        $user = $request->user();

        if (! $user) {
            return false;
        }

        $favoriteIds = $request->attributes->get('favorite_product_ids');

        if ($favoriteIds === null) {
            $favoriteIds = ProductFavorite::query()
                ->where('user_id', $user->id)
                ->pluck('product_id')
                ->flip()
                ->all();

            $request->attributes->set('favorite_product_ids', $favoriteIds);
        }

        return isset($favoriteIds[$this->id]);
    }
}
