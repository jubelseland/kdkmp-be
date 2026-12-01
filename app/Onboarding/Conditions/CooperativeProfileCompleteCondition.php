<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;

class CooperativeProfileCompleteCondition extends CooperativeCondition
{
    /**
     * Kolom profil yang wajib terisi agar langkah dianggap selesai.
     *
     * @var array<int, string>
     */
    public const REQUIRED_FIELDS = ['legal_number', 'address', 'phone', 'logo'];

    public static function label(): string
    {
        return 'Profil koperasi lengkap';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (blank($cooperative->getAttribute($field))) {
                return false;
            }
        }

        return true;
    }
}
