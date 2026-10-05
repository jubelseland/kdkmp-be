<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\HealthCategory;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Widgets\Widget;

class PimpinanKkpkkCategoryStats extends Widget
{
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.kkpkk-category-stats';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $summary = app(KkpkkOverviewService::class)->mvpSummary($this->resolvedPeriod());
        $counts = $summary['category_counts'] ?? [];

        $cards = collect(HealthCategory::cases())
            ->map(function (HealthCategory $category) use ($counts): array {
                return [
                    'label' => $category->label(),
                    'meaning' => $category->meaning(),
                    'count' => (int) ($counts[$category->value]['count'] ?? 0),
                    'icon' => $category->icon(),
                    'tone' => $category->cardTone(),
                ];
            })
            ->all();

        return [
            'cards' => $cards,
        ];
    }
}
