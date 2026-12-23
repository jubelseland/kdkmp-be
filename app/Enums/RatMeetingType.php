<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RatMeetingType: string implements HasLabel
{
    case Annual = 'tahunan';
    case Extraordinary = 'luar_biasa';

    public function getLabel(): string
    {
        return match ($this) {
            self::Annual => 'RAT Tahunan',
            self::Extraordinary => 'Rapat Anggota Luar Biasa',
        };
    }
}
