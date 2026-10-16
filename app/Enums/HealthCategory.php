<?php

namespace App\Enums;

/**
 * Kategori per-indikator (bukan predikat skor akhir KKPKK resmi).
 * Nilai kredit 1–4 dari tabel ambang KKHP.
 */
enum HealthCategory: string
{
    case Sehat = 'sehat';
    case CukupSehat = 'cukup_sehat';
    case KurangSehat = 'kurang_sehat';
    case TidakSehat = 'tidak_sehat';

    public function label(): string
    {
        return match ($this) {
            self::Sehat => 'Sehat',
            self::CukupSehat => 'Cukup Sehat',
            self::KurangSehat => 'Kurang Sehat',
            self::TidakSehat => 'Tidak Sehat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sehat => 'success',
            self::CukupSehat => 'info',
            self::KurangSehat => 'warning',
            self::TidakSehat => 'danger',
        };
    }

    public function meaning(): string
    {
        return match ($this) {
            self::Sehat => 'Kredit 1',
            self::CukupSehat => 'Kredit 2',
            self::KurangSehat => 'Kredit 3',
            self::TidakSehat => 'Kredit 4',
        };
    }

    public function hexColor(): string
    {
        return match ($this) {
            self::Sehat => '#22c55e',
            self::CukupSehat => '#3b82f6',
            self::KurangSehat => '#f59e0b',
            self::TidakSehat => '#ef4444',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Sehat => 'heroicon-o-check-circle',
            self::CukupSehat => 'heroicon-o-information-circle',
            self::KurangSehat => 'heroicon-o-exclamation-triangle',
            self::TidakSehat => 'heroicon-o-x-circle',
        };
    }

    /**
     * @return array{bg: string, badge: string, value: string, icon: string, bar: string, border: string}
     */
    public function cardTone(): array
    {
        return match ($this) {
            self::Sehat => [
                'bg' => 'bg-success-50 dark:bg-success-400/10',
                'badge' => 'text-success-700 dark:text-success-400',
                'value' => 'text-success-700 dark:text-success-300',
                'icon' => 'text-success-600 dark:text-success-400',
                'bar' => 'bg-success-500',
                'border' => 'border-success-100 dark:border-success-400/20',
            ],
            self::CukupSehat => [
                'bg' => 'bg-info-50 dark:bg-info-400/10',
                'badge' => 'text-info-700 dark:text-info-400',
                'value' => 'text-info-700 dark:text-info-300',
                'icon' => 'text-info-600 dark:text-info-400',
                'bar' => 'bg-info-500',
                'border' => 'border-info-100 dark:border-info-400/20',
            ],
            self::KurangSehat => [
                'bg' => 'bg-warning-50 dark:bg-warning-400/10',
                'badge' => 'text-warning-700 dark:text-warning-400',
                'value' => 'text-warning-700 dark:text-warning-300',
                'icon' => 'text-warning-600 dark:text-warning-400',
                'bar' => 'bg-warning-500',
                'border' => 'border-warning-100 dark:border-warning-400/20',
            ],
            self::TidakSehat => [
                'bg' => 'bg-danger-50 dark:bg-danger-400/10',
                'badge' => 'text-danger-700 dark:text-danger-400',
                'value' => 'text-danger-700 dark:text-danger-300',
                'icon' => 'text-danger-600 dark:text-danger-400',
                'bar' => 'bg-danger-500',
                'border' => 'border-danger-100 dark:border-danger-400/20',
            ],
        };
    }

    /**
     * Kategori satu KDKMP dari skor gabungan (%) — ambang sama dengan predikat KKPKK.
     */
    public static function fromScorePercent(float $scorePercent): self
    {
        return match (true) {
            $scorePercent >= 80.0 => self::Sehat,
            $scorePercent >= 66.0 => self::CukupSehat,
            $scorePercent >= 51.0 => self::KurangSehat,
            default => self::TidakSehat,
        };
    }

    public function scoreRangeLabel(): string
    {
        return match ($this) {
            self::Sehat => 'Skor ≥ 80',
            self::CukupSehat => 'Skor 66–79',
            self::KurangSehat => 'Skor 51–65',
            self::TidakSehat => 'Skor < 51',
        };
    }

    public static function fromCredit(int $credit): self
    {
        return match ($credit) {
            1 => self::Sehat,
            2 => self::CukupSehat,
            3 => self::KurangSehat,
            default => self::TidakSehat,
        };
    }
}
