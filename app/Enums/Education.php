<?php

namespace App\Enums;

use App\Enums\Concerns\HasMemberOptions;

/**
 * Pendidikan terakhir anggota.
 */
enum Education: string
{
    use HasMemberOptions;

    case TidakSekolah = 'tidak_sekolah';
    case Paud = 'paud';
    case Tk = 'tk';
    case Sd = 'sd';
    case Smp = 'smp';
    case Sma = 'sma';
    case D1 = 'd1';
    case D2 = 'd2';
    case D3 = 'd3';
    case S1 = 's1';
    case S2 = 's2';
    case S3 = 's3';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::TidakSekolah => 'Tidak Sekolah',
            self::Paud => 'PAUD',
            self::Tk => 'TK/RA',
            self::Sd => 'SD/MI/Sederajat',
            self::Smp => 'SMP/MTs/Sederajat',
            self::Sma => 'SMA/MA/SMK/Sederajat',
            self::D1 => 'Diploma 1 (D1)',
            self::D2 => 'Diploma 2 (D2)',
            self::D3 => 'Diploma 3 (D3)',
            self::S1 => 'Sarjana (S1/D4)',
            self::S2 => 'Magister (S2)',
            self::S3 => 'Doktor (S3)',
            self::Lainnya => 'Lainnya',
        };
    }
}
