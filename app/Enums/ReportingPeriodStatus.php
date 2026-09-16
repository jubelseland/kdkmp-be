<?php

namespace App\Enums;

enum ReportingPeriodStatus: string
{
    case Open = 'open';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Locked => 'Terkunci',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'success',
            self::Locked => 'gray',
        };
    }
}
