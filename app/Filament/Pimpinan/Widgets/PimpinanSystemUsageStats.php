<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Support\Pimpinan\CooperativeDrilldownUrl;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanSystemUsageStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 5;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Pemakaian sistem';

    protected ?string $description = 'Status pemakaian SIMERAHPUTIH dilihat dari akun pengurus/pengawas dan aktivitas di sistem.';

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $summary = $this->dashboardSummary();
        $districtId = $this->dashboardDistrictId();
        $levels = $summary['usage_levels'] ?? [];

        return collect(SystemUsageLevel::cases())
            ->map(fn (SystemUsageLevel $level): Stat => Stat::make(
                $level->label(),
                number_format((int) ($levels[$level->value] ?? 0), 0, ',', '.')
            )
                ->url(CooperativeDrilldownUrl::systemUsage($level, $districtId))
                ->color($level->color()))
            ->all();
    }
}
