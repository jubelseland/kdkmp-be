<?php

namespace App\Enums;

/**
 * Empat aspek KKPKK / ruang lingkup monev BA LHP.
 * Sumber: docs/product/portal-pimpinan.md (BA LHP + formula KKPKK Non-KSP).
 */
enum MonitoringAspect: string
{
    case TataKelola = 'tata_kelola';
    case ProfilRisiko = 'profil_risiko';
    case KinerjaKeuangan = 'kinerja_keuangan';
    case Permodalan = 'permodalan';

    public function label(): string
    {
        return match ($this) {
            self::TataKelola => 'A. Tata Kelola',
            self::ProfilRisiko => 'B. Profil Risiko',
            self::KinerjaKeuangan => 'C. Kinerja Keuangan',
            self::Permodalan => 'D. Permodalan',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $aspect): array => [$aspect->value => $aspect->label()])
            ->all();
    }
}
