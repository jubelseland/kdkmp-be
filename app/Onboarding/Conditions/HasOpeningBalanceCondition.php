<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;

class HasOpeningBalanceCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah mencatat saldo awal';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return $cooperative->journalEntries()
            ->where('journal_type', 'opening_balance')
            ->exists();
    }
}
