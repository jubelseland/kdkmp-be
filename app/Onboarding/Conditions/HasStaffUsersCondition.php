<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;

class HasStaffUsersCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah menambahkan pengguna lain (pengurus/kasir)';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return $cooperative->users()->count() >= 2;
    }
}
