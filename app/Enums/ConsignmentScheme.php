<?php

declare(strict_types=1);

namespace App\Enums;

/** Cara membagi hasil jual barang titipan antara penitip dan koperasi. */
enum ConsignmentScheme: string
{
    /** Penitip menetapkan harga dasar, toko menetapkan harga jual; selisihnya bagian koperasi. */
    case Margin = 'margin';

    /** Koperasi memotong komisi berupa persen dari harga jual normal. */
    case Percent = 'percent';

    /** Koperasi memotong komisi rupiah tetap per barang (per kg untuk timbangan). */
    case Nominal = 'nominal';

    public function label(): string
    {
        return match ($this) {
            self::Margin => 'Selisih harga',
            self::Percent => 'Komisi persen',
            self::Nominal => 'Komisi rupiah',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }

    /** Nama angka yang disepakati, untuk formulir dan nota. */
    public function valueLabel(): string
    {
        return match ($this) {
            self::Margin => 'Harga dasar penitip',
            self::Percent => 'Komisi koperasi (%)',
            self::Nominal => 'Komisi koperasi',
        };
    }

    /** Kesepakatan dalam satu kalimat pendek, mis. "Komisi 10%". */
    public function describe(float $value): string
    {
        return match ($this) {
            self::Margin => 'Harga dasar Rp'.number_format($value, 0, ',', '.'),
            self::Percent => 'Komisi '.rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',').'%',
            self::Nominal => 'Komisi Rp'.number_format($value, 0, ',', '.'),
        };
    }
}
