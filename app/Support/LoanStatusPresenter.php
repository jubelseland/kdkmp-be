<?php

namespace App\Support;

/**
 * Label, warna, dan ikon status pinjaman di panel admin, satu tempat agar tabel, tab, filter, dan detail seragam.
 */
final class LoanStatusPresenter
{
    /**
     * @var array<string, array{label: string, color: string, icon: string}>
     */
    private const STATUSES = [
        'pending' => ['label' => 'Menunggu Persetujuan', 'color' => 'warning', 'icon' => 'heroicon-o-clock'],
        'approved' => ['label' => 'Disetujui', 'color' => 'info', 'icon' => 'heroicon-o-check-circle'],
        'rejected' => ['label' => 'Ditolak', 'color' => 'danger', 'icon' => 'heroicon-o-x-circle'],
        'active' => ['label' => 'Berjalan', 'color' => 'info', 'icon' => 'heroicon-o-banknotes'],
        'completed' => ['label' => 'Lunas', 'color' => 'success', 'icon' => 'heroicon-o-check-circle'],
        'defaulted' => ['label' => 'Macet', 'color' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
        'cancelled' => ['label' => 'Dibatalkan', 'color' => 'gray', 'icon' => 'heroicon-o-x-circle'],
    ];

    public static function label(string $status): string
    {
        return self::STATUSES[$status]['label'] ?? $status;
    }

    public static function color(string $status): string
    {
        return self::STATUSES[$status]['color'] ?? 'gray';
    }

    public static function icon(string $status): string
    {
        return self::STATUSES[$status]['icon'] ?? 'heroicon-o-question-mark-circle';
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_map(fn (array $status): string => $status['label'], self::STATUSES);
    }
}
