<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\PosTransaction;

class HasCompletedPosSaleCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah menyelesaikan penjualan di kasir';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return PosTransaction::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->where('status', 'completed')
            ->exists();
    }
}
