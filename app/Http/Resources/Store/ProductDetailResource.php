<?php

declare(strict_types=1);

namespace App\Http\Resources\Store;

use App\Http\Resources\ApiJsonResource;
use App\Http\Resources\Store\Concerns\TransformsStoreProduct;
use Illuminate\Http\Request;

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
