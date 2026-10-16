<?php

namespace App\Enums;

/**
 * Status kunjungan monitoring (otomatis dari tanggal kunjungan), bukan status tindak lanjut rekomendasi.
 */
enum MonitoringStatus: string
{
    case Belum = 'belum';
    case Sudah = 'sudah';

    public function label(): string
    {
        return match ($this) {
            self::Belum => 'Belum dimonitor',
            self::Sudah => 'Sudah dimonitor',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Belum => 'gray',
            self::Sudah => 'success',
        };
    }
}
