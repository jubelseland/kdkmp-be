<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Services\Pimpinan\LaporanRingkasService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanLaporanMvpStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 4;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Penilaian 6 indikator kinerja';

    protected function getStats(): array
    {
        $kkpkk = app(LaporanRingkasService::class)->build(
            $this->dashboardPeriod(),
            $this->dashboardDistrictId(),
        )['kkpkk_mvp'];

        $average = ($kkpkk['average_mvp_score'] ?? null) !== null
            ? number_format((float) $kkpkk['average_mvp_score'], 1, ',', '.').'%'
            : '—';

        $stats = [
            Stat::make(
                'KDKMP dinilai',
                number_format((int) ($kkpkk['assessed_cooperatives'] ?? 0), 0, ',', '.')
            )
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color('primary'),
            Stat::make('Rata-rata skor', $average)
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->color('success'),
        ];

        foreach ($kkpkk['category_counts'] ?? [] as $category) {
            $stats[] = Stat::make(
                $category['label'],
                number_format((int) $category['count'], 0, ',', '.')
            )
                ->description('KDKMP (skor gabungan)');
        }

        return $stats;
    }
}
