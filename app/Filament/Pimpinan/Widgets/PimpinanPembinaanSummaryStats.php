<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\PembinaanOverviewService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanPembinaanSummaryStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan pembinaan';

    protected function getStats(): array
    {
        $summary = app(PembinaanOverviewService::class)->summary($this->resolvedPeriod());

        return [
            Stat::make('Periode', $summary['period']['label'] ?? 'Semua periode')
                ->description('Triwulan terpilih')
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color('primary'),
            Stat::make(
                'Sudah ada bukti',
                number_format((int) $summary['with_evidence'], 0, ',', '.')
            )
                ->description('PDF yang sudah diunggah petugas')
                ->descriptionIcon(Heroicon::OutlinedDocumentCheck)
                ->color('success'),
        ];
    }
}
