<?php

namespace App\Enums;

enum CooperativeType: string
{
    case KDKMP = 'kdkmp';
    case Umum  = 'umum';

    public function label(): string
    {
        return match ($this) {
            self::KDKMP => 'Koperasi Merah Putih',
            self::Umum  => 'Koperasi Umum',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::KDKMP => 'danger',
            self::Umum  => 'warning',
        };
    }

    public function panelId(): string
    {
        return match ($this) {
            self::KDKMP => 'admin',
            self::Umum  => 'koperasi',
        };
    }
}
