<?php

namespace App\Enums;

enum Quarter: int
{
    case Q1 = 1;
    case Q2 = 2;
    case Q3 = 3;
    case Q4 = 4;

    public function roman(): string
    {
        return match ($this) {
            self::Q1 => 'I',
            self::Q2 => 'II',
            self::Q3 => 'III',
            self::Q4 => 'IV',
        };
    }

    public function label(): string
    {
        return 'Triwulan '.$this->roman();
    }
}
