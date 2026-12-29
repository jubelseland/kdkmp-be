<?php

declare(strict_types=1);

namespace App\Enums;

/** Bentuk supplier, menentukan nomor identitas yang diminta. */
enum SupplierType: string
{
    case Individual = 'individual';

    case Business = 'business';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Perorangan',
            self::Business => 'Badan usaha',
        };
    }

    public function identityLabel(): string
    {
        return match ($this) {
            self::Individual => 'No. KTP',
            self::Business => 'NIB',
        };
    }

    /** Jumlah angka KTP dan NIB yang sah. */
    public function identityLength(): int
    {
        return match ($this) {
            self::Individual => 16,
            self::Business => 13,
        };
    }

    public function nameLabel(): string
    {
        return match ($this) {
            self::Individual => 'Nama lengkap',
            self::Business => 'Nama badan usaha',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
