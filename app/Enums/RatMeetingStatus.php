<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Siklus rapat anggota: draf → diumumkan (bahan dibekukan) → berlangsung → disahkan, atau dibatalkan.
 */
enum RatMeetingStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Announced = 'announced';
    case InProgress = 'in_progress';
    case Ratified = 'ratified';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Announced => 'Diumumkan',
            self::InProgress => 'Berlangsung',
            self::Ratified => 'Disahkan',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Announced => 'info',
            self::InProgress => 'warning',
            self::Ratified => 'success',
            self::Cancelled => 'danger',
        };
    }
}
