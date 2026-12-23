<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Simpanan mana yang boleh dipakai membayar lewat metode pembayaran "Saldo simpanan".
 * Simpanan wajib (pokok/wajib) tidak pernah ikut: itu modal koperasi.
 */
enum SavingBalanceScope: string implements HasLabel
{
    case Voluntary = 'voluntary';
    case Withdrawable = 'withdrawable';

    public function getLabel(): string
    {
        return match ($this) {
            self::Voluntary => 'Hanya Simpanan Sukarela',
            self::Withdrawable => 'Semua simpanan yang boleh ditarik',
        };
    }

    public function label(): string
    {
        return $this->getLabel();
    }
}
