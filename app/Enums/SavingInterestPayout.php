<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SavingInterestPayout: string implements HasLabel
{
    case ToBalance = 'to_balance';
    case Cash = 'cash';

    public function getLabel(): string
    {
        return match ($this) {
            self::ToBalance => 'Ditambahkan ke saldo simpanan',
            self::Cash => 'Dibayar tunai',
        };
    }
}
