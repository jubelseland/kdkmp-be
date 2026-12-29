<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Cara membagi hasil jual barang titipan antara penitip dan koperasi. Layar hanya memakai Margin (isian "Bagian
 * penitip"); komisi tetap dihitung untuk kesepakatan lama yang sudah tersimpan.
 */
enum ConsignmentScheme: string
{
    /** Bagian penitip per barang ditetapkan dalam rupiah; selisihnya dengan harga jual menjadi bagian koperasi. */
    case Margin = 'margin';

    /** Koperasi memotong komisi berupa persen dari harga jual normal. */
    case Percent = 'percent';

    /** Koperasi memotong komisi rupiah tetap per barang (per kg untuk timbangan). */
    case Nominal = 'nominal';

    public function label(): string
    {
        return match ($this) {
            self::Margin => 'Bagian penitip',
            self::Percent => 'Komisi persen',
            self::Nominal => 'Komisi rupiah',
        };
    }

    /** Nama angka yang disepakati, untuk formulir dan nota. */
    public function valueLabel(): string
    {
        return match ($this) {
            self::Margin => 'Bagian penitip',
            self::Percent => 'Komisi koperasi (%)',
            self::Nominal => 'Komisi koperasi',
        };
    }

    /** Kesepakatan dalam satu kalimat pendek, mis. "Komisi 10%". */
    public function describe(float $value): string
    {
        return match ($this) {
            self::Margin => 'Bagian penitip Rp'.number_format($value, 0, ',', '.'),
            self::Percent => 'Komisi '.rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',').'%',
            self::Nominal => 'Komisi Rp'.number_format($value, 0, ',', '.'),
        };
    }
}
