<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;

class HasSavingTypesCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya jenis simpanan';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return $cooperative->savingTypes()->exists();
    }
}
