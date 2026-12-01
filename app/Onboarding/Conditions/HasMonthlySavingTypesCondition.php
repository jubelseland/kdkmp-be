<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\SavingType;

/**
 * Dipakai sebagai syarat tampil: langkah tagihan bulanan hanya relevan bagi koperasi
 * yang punya jenis simpanan dengan tagihan otomatis bulanan (umumnya simpanan wajib).
 */
class HasMonthlySavingTypesCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Punya jenis simpanan dengan tagihan bulanan';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return SavingType::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->where('is_active', true)
            ->where('is_auto_generate_monthly', true)
            ->exists();
    }
}
