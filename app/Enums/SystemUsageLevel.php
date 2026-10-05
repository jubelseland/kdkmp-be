<?php

namespace App\Enums;

/**
 * Kontrak level pemakaian SIMERAHPUTIH — satu definisi, dipakai semua widget/tabel.
 * Dihitung live dari data yang ada (akun tertaut + jurnal), bukan snapshot triwulan.
 */
enum SystemUsageLevel: string
{
    case BelumAkun = 'belum_akun';
    case AkunBelumPakai = 'akun_belum_pakai';
    case PakaiSebagian = 'pakai_sebagian';
    case PakaiAktif = 'pakai_aktif';

    public function label(): string
    {
        return match ($this) {
            self::BelumAkun => 'Belum Akun',
            self::AkunBelumPakai => 'Punya Akun, Belum Pakai',
            self::PakaiSebagian => 'Pakai Sebagian',
            self::PakaiAktif => 'Pakai Aktif',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::BelumAkun => 'danger',
            self::AkunBelumPakai => 'warning',
            self::PakaiSebagian => 'info',
            self::PakaiAktif => 'success',
        };
    }
}
