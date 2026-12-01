<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\Inventory;

class HasStockInCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah mencatat stok masuk';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return Inventory::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->where('type', 'in')
            ->exists();
    }
}
