<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\SavingAccount;

class HasSavingAccountsCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya rekening simpanan anggota';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return SavingAccount::query()->where('cooperative_id', $cooperative->getKey())->exists();
    }
}
