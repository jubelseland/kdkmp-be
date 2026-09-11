<?php

namespace App\Enums;

enum Affiliation: string
{
    case Cooperative = 'cooperative';
    case Dinas = 'dinas';
    case Pimpinan = 'pimpinan';
    case Ops = 'ops';

    public function requiresCooperative(): bool
    {
        return $this === self::Cooperative;
    }

    public function label(): string
    {
        return match ($this) {
            self::Cooperative => 'Pengelola koperasi',
            self::Dinas => 'Dinas koperasi',
            self::Pimpinan => 'Pimpinan',
            self::Ops => 'Operasional platform',
        };
    }
}
