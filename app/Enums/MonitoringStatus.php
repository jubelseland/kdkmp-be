<?php

namespace App\Enums;

enum MonitoringStatus: string
{
    case Belum = 'belum';
    case Sudah = 'sudah';

    public function label(): string
    {
        return match ($this) {
            self::Belum => 'Belum',
            self::Sudah => 'Sudah',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Belum => 'gray',
            self::Sudah => 'success',
        };
    }
}
