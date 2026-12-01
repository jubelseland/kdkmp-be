<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\SavingObligation;

class HasPaidObligationCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah mengonfirmasi pembayaran tagihan simpanan';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return SavingObligation::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->where('status', 'paid')
            ->exists();
    }
}
