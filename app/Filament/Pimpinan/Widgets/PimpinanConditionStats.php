<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\ConditionClassification;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Support\Pimpinan\CooperativeDrilldownUrl;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class PimpinanConditionStats extends Widget
{
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.condition-stats';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $districtId = $this->dashboardDistrictId();
        $period = $this->dashboardPeriod();
        $counts = $this->dashboardSummary()['condition_counts'] ?? [];

        $cards = collect(ConditionClassification::cases())
            ->map(function (ConditionClassification $level) use ($counts, $period, $districtId): array {
                $tone = $level->cardTone();

                return [
                    'level' => $level,
                    'label' => $level->label(),
                    'meaning' => $level->meaning(),
                    'count' => (int) ($counts[$level->value] ?? 0),
                    'url' => CooperativeDrilldownUrl::condition($level, $period?->id, $districtId),
                    'icon' => $level->icon(),
                    'tone' => $tone,
                ];
            })
            ->all();

        return [
            'cards' => $cards,
        ];
    }
}
