<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Saldo mana yang dipakai untuk menghitung jasa simpanan dalam satu bulan.
 */
enum SavingInterestBasis: string implements HasLabel
{
    case DailyAverage = 'daily_average';
    case LowestBalance = 'lowest_balance';
    case MonthEnd = 'month_end';

    public function getLabel(): string
    {
        return match ($this) {
            self::DailyAverage => 'Rata-rata saldo harian',
            self::LowestBalance => 'Saldo terendah dalam bulan',
            self::MonthEnd => 'Saldo akhir bulan',
        };
    }
}
