<?php

namespace App\Enums;

/**
 * Status tautan pengurus/pengawas SIMKOPDES ke anggota SIMERAHPUTIH (resolve by NIK).
 *
 * Asumsi kerja: onboard = punya akun login; tidak auto-create member.
 */
enum OfficialLinkStatus: string
{
    case BelumAnggota = 'belum_anggota';
    case TertautTanpaAkun = 'tertaut_tanpa_akun';
    case PunyaAkun = 'punya_akun';

    public function label(): string
    {
        return match ($this) {
            self::BelumAnggota => 'Belum anggota',
            self::TertautTanpaAkun => 'Anggota tanpa akun',
            self::PunyaAkun => 'Punya akun',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::BelumAnggota => 'gray',
            self::TertautTanpaAkun => 'warning',
            self::PunyaAkun => 'success',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])
            ->all();
    }
}
