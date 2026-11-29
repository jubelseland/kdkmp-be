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

class PimpinanLaporanPembinaanStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 3;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Pembinaan & tindak lanjut';

    protected function getStats(): array
    {
        $pembinaan = app(LaporanRingkasService::class)->build(
            $this->dashboardPeriod(),
            $this->dashboardDistrictId(),
        )['pembinaan'];

        return [
            Stat::make('Total rekomendasi', number_format((int) ($pembinaan['findings_total'] ?? 0), 0, ',', '.'))
                ->descriptionIcon(Heroicon::OutlinedQueueList)
                ->color('gray'),
            Stat::make('Selesai', number_format((int) ($pembinaan['done'] ?? 0), 0, ',', '.'))
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('success'),
            Stat::make('Menunggu verifikasi', number_format((int) ($pembinaan['submitted'] ?? 0), 0, ',', '.'))
                ->descriptionIcon(Heroicon::OutlinedInboxArrowDown)
                ->color('info'),
            Stat::make('Belum selesai', number_format((int) ($pembinaan['open'] ?? 0), 0, ',', '.'))
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color('warning'),
            Stat::make('Terlambat', number_format((int) ($pembinaan['overdue'] ?? 0), 0, ',', '.'))
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color('danger'),
            Stat::make('Sudah ada bukti', number_format((int) ($pembinaan['with_evidence'] ?? 0), 0, ',', '.'))
                ->descriptionIcon(Heroicon::OutlinedDocumentCheck)
                ->color('info'),
        ];
    }
}
