<?php

namespace App\Enums;

/**
 * Klasifikasi kondisi KDKMP (4 warna) — draft MVP fase 5.
 * Digabung dengan prioritas terburuk antar dimensi (bukan rata-rata).
 * Sumber: docs/product/portal-pimpinan.md — asumsi kerja hingga dikunci dinas.
 */
enum ConditionClassification: string
{
    case Prioritas = 'prioritas';
    case PerluPembinaan = 'perlu_pembinaan';
    case Cukup = 'cukup';
    case Baik = 'baik';

    public function label(): string
    {
        return match ($this) {
            self::Prioritas => 'Prioritas',
            self::PerluPembinaan => 'Perlu Pembinaan',
            self::Cukup => 'Cukup',
            self::Baik => 'Baik',
        };
    }

    public function meaning(): string
    {
        return match ($this) {
            self::Prioritas => 'Intervensi segera',
            self::PerluPembinaan => 'Ada permasalahan',
            self::Cukup => 'Masih perlu pendampingan',
            self::Baik => 'Aman',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Prioritas => 'danger',
            self::PerluPembinaan => 'warning',
            self::Cukup => 'info',
            self::Baik => 'success',
        };
    }

    /**
     * Hex warna chart / accent bar.
     */
    public function hexColor(): string
    {
        return match ($this) {
            self::Prioritas => '#ef4444',
            self::PerluPembinaan => '#f59e0b',
            self::Cukup => '#3b82f6',
            self::Baik => '#22c55e',
        };
    }

    /**
     * Kelas Tailwind untuk kartu status berwarna (background lembut + teks + bar).
     *
     * @return array{bg: string, badge: string, value: string, icon: string, bar: string, border: string}
     */
    public function cardTone(): array
    {
        return match ($this) {
            self::Prioritas => [
                'bg' => 'bg-danger-50 dark:bg-danger-400/10',
                'badge' => 'text-danger-700 dark:text-danger-400',
                'value' => 'text-danger-700 dark:text-danger-300',
                'icon' => 'text-danger-600 dark:text-danger-400',
                'bar' => 'bg-danger-500',
                'border' => 'border-danger-100 dark:border-danger-400/20',
            ],
            self::PerluPembinaan => [
                'bg' => 'bg-warning-50 dark:bg-warning-400/10',
                'badge' => 'text-warning-700 dark:text-warning-400',
                'value' => 'text-warning-700 dark:text-warning-300',
                'icon' => 'text-warning-600 dark:text-warning-400',
                'bar' => 'bg-warning-500',
                'border' => 'border-warning-100 dark:border-warning-400/20',
            ],
            self::Cukup => [
                'bg' => 'bg-info-50 dark:bg-info-400/10',
                'badge' => 'text-info-700 dark:text-info-400',
                'value' => 'text-info-700 dark:text-info-300',
                'icon' => 'text-info-600 dark:text-info-400',
                'bar' => 'bg-info-500',
                'border' => 'border-info-100 dark:border-info-400/20',
            ],
            self::Baik => [
                'bg' => 'bg-success-50 dark:bg-success-400/10',
                'badge' => 'text-success-700 dark:text-success-400',
                'value' => 'text-success-700 dark:text-success-300',
                'icon' => 'text-success-600 dark:text-success-400',
                'bar' => 'bg-success-500',
                'border' => 'border-success-100 dark:border-success-400/20',
            ],
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Prioritas => 'heroicon-o-exclamation-triangle',
            self::PerluPembinaan => 'heroicon-o-hand-raised',
            self::Cukup => 'heroicon-o-information-circle',
            self::Baik => 'heroicon-o-check-circle',
        };
    }

    /**
     * Semakin besar = semakin buruk (untuk worst-wins).
     */
    public function severity(): int
    {
        return match ($this) {
            self::Prioritas => 4,
            self::PerluPembinaan => 3,
            self::Cukup => 2,
            self::Baik => 1,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])
            ->all();
    }

    /**
     * @param  list<self>  $levels
     */
    public static function worst(array $levels): self
    {
        $levels = array_values(array_filter($levels));

        if ($levels === []) {
            return self::Cukup;
        }

        return collect($levels)
            ->sortByDesc(fn (self $level): int => $level->severity())
            ->first();
    }
}
