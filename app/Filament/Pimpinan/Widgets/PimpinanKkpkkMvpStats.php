<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesKkpkkFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanKkpkkMvpStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use ResolvesKkpkkFilters;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan penilaian';

    protected function getDescription(): ?string
    {
        $indicator = $this->kkpkkIndicator();

        return $indicator === null
            ? 'Rata-rata skor dari enam indikator kinerja yang sudah diisi.'
            : 'Rata-rata skor indikator '.$indicator->label().'.';
    }

    protected function getStats(): array
    {
        $summary = app(KkpkkOverviewService::class)->mvpSummary(...$this->kkpkkScope());
        $indicator = $this->kkpkkIndicator();

        $average = $summary['average_mvp_score'] === null
            ? 'Belum ada data'
            : number_format((float) $summary['average_mvp_score'], 1, ',', '.').'%';

        return [
            Stat::make('Periode', $summary['period']['label'] ?? 'Semua periode')
                ->description($summary['period'] === null ? 'Penilaian terbaru tiap KDKMP' : 'Triwulan terpilih')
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
                ->description($indicator === null ? 'Dari 6 indikator' : 'Indikator '.$indicator->shortLabel())
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->color('success'),
        ];
    }
}
