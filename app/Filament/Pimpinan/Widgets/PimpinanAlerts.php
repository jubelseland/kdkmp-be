<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\ConditionClassification;
use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Pages\PembinaanOverview;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Support\Pimpinan\CooperativeDrilldownUrl;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Blok peringatan intervensi — diletakkan tinggi di Ringkasan agar cepat ditindaklanjuti.
 */
class PimpinanAlerts extends Widget
{
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.alerts';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $districtId = $this->dashboardDistrictId();
        $period = $this->dashboardPeriod();
        $summary = $this->dashboardSummary();

        return [
            'summary' => $summary,
            'belumAkunCount' => (int) ($summary['usage_levels'][SystemUsageLevel::BelumAkun->value] ?? 0),
            'pembinaanUrl' => PembinaanOverview::getUrl(),
            'drilldowns' => [
                'belum_akun' => CooperativeDrilldownUrl::systemUsage(SystemUsageLevel::BelumAkun, $districtId),
                'prioritas' => CooperativeDrilldownUrl::condition(
                    ConditionClassification::Prioritas,
                    $period?->id,
                    $districtId,
                ),
                'perlu_pembinaan' => CooperativeDrilldownUrl::condition(
                    ConditionClassification::PerluPembinaan,
                    $period?->id,
                    $districtId,
                ),
                'monitoring_belum' => $period
                    ? CooperativeDrilldownUrl::monitoring('belum', $period->id, $districtId)
                    : null,
            ],
        ];
    }
}
