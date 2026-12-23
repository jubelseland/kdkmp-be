<?php

namespace App\Filament\Resources\Loans\Widgets;

use App\Services\LoanCollectibilityService;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

/**
 * Ringkasan kolektibilitas pinjaman: sisa pokok, NPL, PPAP, dan jumlah pinjaman per kualitas.
 */
class LoanCollectibilityStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    private const LEVEL_COLORS = [
        'lancar' => 'success',
        'kurang_lancar' => 'warning',
        'diragukan' => 'danger',
        'macet' => 'danger',
    ];

    protected function getColumns(): int
    {
        return 4;
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $summary = app(LoanCollectibilityService::class)->summary((int) Filament::getTenant()?->getKey());

        $stats = [
            Stat::make('Sisa Pokok', 'Rp '.number_format($summary['total_outstanding'], 0, ',', '.'))
                ->description($summary['total_loans'].' pinjaman berjalan')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary'),
            Stat::make('Rasio NPL', number_format($summary['npl_ratio'], 2, ',', '.').'%')
                ->description('Sisa pokok kurang lancar ke bawah')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($summary['npl_ratio'] > 0 ? 'danger' : 'success'),
            Stat::make('Penyisihan (PPAP)', 'Rp '.number_format($summary['total_provision'], 0, ',', '.'))
                ->description('Cadangan kerugian piutang')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('warning'),
            Stat::make('Total Pinjaman', $summary['total_loans'])
                ->description('Punya angsuran belum lunas')
                ->descriptionIcon('heroicon-m-document-text')
                ->color('gray'),
        ];

        foreach ($summary['levels'] as $key => $level) {
            $stats[] = Stat::make($level['label'], $level['loans'])
                ->description('Rp '.number_format($level['outstanding'], 0, ',', '.'))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color(self::LEVEL_COLORS[$key] ?? 'gray');
        }

        return $stats;
    }
}
