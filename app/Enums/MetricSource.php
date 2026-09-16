<?php

namespace App\Enums;

/**
 * Sumber angka pada snapshot triwulan (Prinsip #5 portal pimpinan).
 * Jangan tampilkan 0 seolah-olah sistem punya data kalau sumbernya unavailable.
 */
enum MetricSource: string
{
    case System = 'system';
    case Manual = 'manual';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::System => 'Sistem',
            self::Manual => 'Manual (monev)',
            self::Unavailable => 'Belum tersedia',
        };
    }
}
