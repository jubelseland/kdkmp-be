<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PimpinanKkpkkMvpStats extends StatsOverviewWidget
{
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan penilaian';

    protected ?string $description = 'Rata-rata skor dari enam indikator kinerja yang sudah diisi.';

    protected function getStats(): array
    {
        $summary = app(KkpkkOverviewService::class)->mvpSummary($this->resolvedPeriod());

        $average = $summary['average_mvp_score'] === null
            ? 'Belum ada data'
            : number_format((float) $summary['average_mvp_score'], 1, ',', '.').'%';

        return [
            Stat::make('Periode', $summary['period']['label'] ?? 'Semua periode')
                ->description('Triwulan terpilih')
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color('primary'),
            Stat::make(
                'KDKMP sudah dinilai',
                number_format((int) $summary['assessed_cooperatives'], 0, ',', '.')
            )
                ->description('Sudah ada penilaian kinerja')
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color('info'),
            Stat::make('Rata-rata skor', $average)
                ->description('Dari 6 indikator')
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->color('success'),
        ];
    }
}
