<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\Store;

class HasStoresCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya toko';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return Store::query()->where('cooperative_id', $cooperative->getKey())->exists();
    }
}
