<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\Product;

class HasActiveProductsCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya produk aktif';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return Product::query()
            ->ownGoods()
            ->where('cooperative_id', $cooperative->getKey())
            ->where('is_active', true)
            ->exists();
    }
}
