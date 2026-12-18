<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Apakah anggota yang keluar pada atau setelah periode SHU masih mendapat bagian.
 */
enum ShuResignedMemberPolicy: string implements HasLabel
{
    case Include = 'include';
    case Exclude = 'exclude';

    public function getLabel(): string
    {
        return match ($this) {
            self::Include => 'Tetap mendapat SHU sesuai masa keanggotaannya',
            self::Exclude => 'Tidak mendapat SHU',
        };
    }
}
