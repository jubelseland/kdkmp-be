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

class PimpinanLaporanSummaryStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan laporan';

    protected function getDescription(): ?string
    {
        $report = $this->report();

        return 'Filter aktif: '.$report['filters']['period_label']
            .' · '.$report['filters']['district_label']
            .' · mode '.$report['filters']['data_mode'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function report(): array
    {
        return app(LaporanRingkasService::class)->build(
            $this->dashboardPeriod(),
            $this->dashboardDistrictId(),
        );
    }

    protected function getStats(): array
    {
        $report = $this->report();
        $profil = $report['profil'];
        $monitoring = $report['monitoring'];
        $pembinaan = $report['pembinaan'];

        return [
            Stat::make(
                'Total KDKMP',
                number_format((int) ($profil['total'] ?? 0), 0, ',', '.')
                    .' / '.number_format((int) ($profil['target'] ?? 274), 0, ',', '.')
            )
                ->description('Terdaftar / target')
                ->descriptionIcon(Heroicon::OutlinedBuildingOffice2)
                ->color('primary'),
            Stat::make(
                'Aktif / Tidak aktif',
                number_format((int) ($profil['active'] ?? 0), 0, ',', '.')
                    .' / '.number_format((int) ($profil['inactive'] ?? 0), 0, ',', '.')
            )
                ->description('Status operasional')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('info'),
            Stat::make(
                'Sudah dimonitor',
                number_format((int) ($monitoring['done'] ?? 0), 0, ',', '.')
                    .' ('.number_format((float) ($monitoring['percent_done'] ?? 0), 0, ',', '.').'%)'
            )
                ->description('Cakupan periode')
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color('success'),
            Stat::make(
                'TL belum selesai',
                number_format((int) (($pembinaan['open'] ?? 0) + ($pembinaan['overdue'] ?? 0)), 0, ',', '.')
            )
                ->description('Belum selesai atau terlambat')
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color('warning'),
        ];
    }
}
