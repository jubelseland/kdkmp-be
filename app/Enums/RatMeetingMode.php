<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RatMeetingMode: string implements HasLabel
{
    case InPerson = 'tatap_muka';
    case Online = 'daring';
    case Hybrid = 'hibrida';

    public function getLabel(): string
    {
        return match ($this) {
            self::InPerson => 'Tatap Muka',
            self::Online => 'Daring',
            self::Hybrid => 'Hibrida (tatap muka dan daring)',
        };
    }
}
