<?php

declare(strict_types=1);

namespace App\Http\Resources\Store;

use App\Http\Resources\ApiJsonResource;
use App\Http\Resources\Store\Concerns\TransformsStoreProduct;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * @mixin Product
 */
class ProductDetailResource extends ApiJsonResource
{
    use TransformsStoreProduct;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->transformStoreProduct($request, includePurchasePrice: true);
    }
}
