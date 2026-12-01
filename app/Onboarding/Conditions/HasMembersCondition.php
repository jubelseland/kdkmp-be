<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;

class HasMembersCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya anggota';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return $cooperative->members()->exists();
    }
}
