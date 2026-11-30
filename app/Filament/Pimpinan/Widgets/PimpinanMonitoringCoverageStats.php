<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\MonitoringOverviewService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanMonitoringCoverageStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Cakupan monitoring';

    protected function getStats(): array
    {
        $summary = app(MonitoringOverviewService::class)->summary(
            $this->resolvedPeriod(),
            $this->resolvedDistrictId(),
        );

        return [
            Stat::make('Periode', $summary['period']['label'] ?? 'Belum dipilih')
                ->description('Triwulan yang sedang dilihat')
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color('primary'),
            Stat::make('Total KDKMP', number_format((int) $summary['total'], 0, ',', '.'))
                ->description('Sesuai filter saat ini')
                ->descriptionIcon(Heroicon::OutlinedBuildingOffice2)
                ->color('gray'),
            Stat::make(
                'Sudah dimonitor',
                number_format((int) $summary['done'], 0, ',', '.')
                    .' ('.number_format((float) $summary['percent_done'], 0, ',', '.').'%)'
            )
                ->description('Sudah ada laporan monitoring')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('success'),
            Stat::make('Belum dimonitor', number_format((int) $summary['not_reported'], 0, ',', '.'))
                ->description('Belum ada laporan monitoring di periode ini')
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color('warning'),
        ];
    }
}
