<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\SavingObligation;
use Illuminate\Database\Eloquent\Builder;

class HasMonthlyObligationsCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah membuat tagihan simpanan bulanan';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return SavingObligation::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->whereHas('savingType', fn (Builder $query): Builder => $query->where('is_auto_generate_monthly', true))
            ->exists();
    }
}
