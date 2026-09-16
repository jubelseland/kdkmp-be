<?php

namespace App\Enums;

enum RoleAudience: string
{
    case Cooperative = 'cooperative';
    case Platform = 'platform';
    case Ops = 'ops';

    public function label(): string
    {
        return match ($this) {
            self::Cooperative => 'Pengelola koperasi',
            self::Platform => 'Platform (dinas/pimpinan)',
            self::Ops => 'Operasional platform',
        };
    }

    public function allowsCooperativeVisibility(): bool
    {
        return $this === self::Cooperative;
    }
}
