<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\ProductCategory;

class HasProductCategoriesCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya kategori produk';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return ProductCategory::query()->where('cooperative_id', $cooperative->getKey())->exists();
    }
}
