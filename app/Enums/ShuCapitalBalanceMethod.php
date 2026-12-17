<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Saldo simpanan mana yang dipakai untuk membagi Jasa Modal.
 */
enum ShuCapitalBalanceMethod: string implements HasLabel
{
    case PeriodEnd = 'period_end';
    case MonthlyAverage = 'monthly_average';

    public function getLabel(): string
    {
        return match ($this) {
            self::PeriodEnd => 'Saldo akhir periode',
            self::MonthlyAverage => 'Rata-rata saldo bulanan',
        };
    }
}
