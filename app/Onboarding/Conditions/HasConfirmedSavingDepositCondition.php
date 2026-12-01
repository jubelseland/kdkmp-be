<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\SavingTransaction;

class HasConfirmedSavingDepositCondition extends CooperativeCondition
{
    /**
     * Jenis transaksi simpanan yang berupa setoran (bukan penarikan).
     *
     * @var array<int, string>
     */
    public const DEPOSIT_TYPES = ['pokok', 'wajib', 'sukarela'];

    public static function label(): string
    {
        return 'Sudah mencatat setoran simpanan yang dikonfirmasi';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return SavingTransaction::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->whereIn('transaction_type', self::DEPOSIT_TYPES)
            ->where('confirmation_status', 'confirmed')
            ->exists();
    }
}
