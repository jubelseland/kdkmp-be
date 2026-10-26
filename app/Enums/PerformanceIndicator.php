<?php

namespace App\Enums;

/**
 * 6 indikator kinerja MVP (centang dinas di KKHP) — bukan full KKPKK 55 komponen.
 * Sumber ambang: KKPKK Non KSP I dan II REV.xlsx sheet KKHP.
 */
enum PerformanceIndicator: string
{
    case Roa = 'roa';
    case Roe = 'roe';
    case OperationalIndependence = 'operational_independence';
    case Bopo = 'bopo';
    case CashToCurrentLiabilities = 'cash_to_current_liabilities';
    case CurrentRatio = 'current_ratio';

    public function label(): string
    {
        return match ($this) {
            self::Roa => 'Rentabilitas Aset (ROA)',
            self::Roe => 'Rentabilitas Ekuitas (ROE)',
            self::OperationalIndependence => 'Kemandirian Operasional',
            self::Bopo => 'Biaya Operasional terhadap Pendapatan Operasional (BOPO)',
            self::CashToCurrentLiabilities => 'Kas dan Bank terhadap Kewajiban Jangka Pendek',
            self::CurrentRatio => 'Aset Lancar terhadap Kewajiban Jangka Pendek',
        };
    }

    /**
     * Label ringkas untuk kolom tabel.
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Roa => 'ROA',
            self::Roe => 'ROE',
            self::OperationalIndependence => 'Kemandirian',
            self::Bopo => 'BOPO',
            self::CashToCurrentLiabilities => 'Kas/Bank',
            self::CurrentRatio => 'Current Ratio',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $indicator): array => [$indicator->value => $indicator->label()])
            ->all();
    }

    public function numeratorLabel(): string
    {
        return match ($this) {
            self::Roa => 'SHU setelah Pajak (EAT)',
            self::Roe => 'SHU setelah Pajak (EAT)',
            self::OperationalIndependence => 'Partisipasi Netto',
            self::Bopo => 'Biaya Operasional',
            self::CashToCurrentLiabilities => 'Kas dan Bank',
            self::CurrentRatio => 'Aset Lancar',
        };
    }

    public function denominatorLabel(): string
    {
        return match ($this) {
            self::Roa => 'Total Aset',
            self::Roe => 'Total Modal Sendiri',
            self::OperationalIndependence => 'Beban Usaha + Beban Perkoperasian',
            self::Bopo => 'Pendapatan Operasional',
            self::CashToCurrentLiabilities => 'Kewajiban Lancar',
            self::CurrentRatio => 'Kewajiban Jangka Pendek',
        };
    }

    public function sort(): int
    {
        return match ($this) {
            self::Roa => 1,
            self::Roe => 2,
            self::OperationalIndependence => 3,
            self::Bopo => 4,
            self::CashToCurrentLiabilities => 5,
            self::CurrentRatio => 6,
        };
    }

    /**
     * Hitung nilai kredit 1–4 dari rasio persen.
     */
    public function creditFromRatio(float $ratioPercent): int
    {
        return match ($this) {
            self::Roa => match (true) {
                $ratioPercent >= 7.0 => 1,
                $ratioPercent >= 5.0 => 2,
                $ratioPercent >= 3.0 => 3,
                default => 4,
            },
            self::Roe => match (true) {
                $ratioPercent >= 10.0 => 1,
                $ratioPercent >= 7.5 => 2,
                $ratioPercent >= 5.0 => 3,
                default => 4,
            },
            self::OperationalIndependence => match (true) {
                $ratioPercent >= 120.0 => 1,
                $ratioPercent >= 110.0 => 2,
                $ratioPercent > 100.0 => 3,
                default => 4,
            },
            self::Bopo => match (true) {
                $ratioPercent > 0.0 && $ratioPercent < 80.0 => 1,
                $ratioPercent < 90.0 => 2,
                $ratioPercent < 100.0 => 3,
                default => 4,
            },
            self::CashToCurrentLiabilities => match (true) {
                $ratioPercent >= 20.0 => 1,
                $ratioPercent >= 15.0 => 2,
                $ratioPercent >= 10.0 => 3,
                default => 4,
            },
            self::CurrentRatio => match (true) {
                $ratioPercent >= 125.0 => 1,
                $ratioPercent > 100.0 => 2,
                $ratioPercent > 75.0 => 3,
                default => 4,
            },
        };
    }
}
