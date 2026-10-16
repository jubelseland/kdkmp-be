<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\HealthCategory;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesKkpkkFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Widgets\Widget;

/**
 * Sebaran KDKMP per kategori (skor gabungan). Klik kartu = saring tabel per KDKMP.
 */
class PimpinanKkpkkCategoryStats extends Widget
{
    use ResolvesKkpkkFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.kkpkk-category-stats';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $summary = app(KkpkkOverviewService::class)->mvpSummary(...$this->kkpkkScope());
        $counts = $summary['category_counts'] ?? [];
        $activeCategory = $this->kkpkkCategory();

        $cards = collect(HealthCategory::cases())
            ->map(fn (HealthCategory $category): array => [
                'key' => $category->value,
                'label' => $category->label(),
                'meaning' => $category->scoreRangeLabel(),
                'count' => (int) ($counts[$category->value]['count'] ?? 0),
                'icon' => $category->icon(),
                'tone' => $category->cardTone(),
                'active' => $activeCategory === $category,
            ])
            ->all();

        return [
            'cards' => $cards,
            'total' => (int) $summary['assessed_cooperatives'],
            'hasActiveCategory' => $activeCategory !== null,
        ];
    }

    public function filterByCategory(?string $category = null): void
    {
        $this->dispatch('kkpkk-filter-category', category: $category);
    }
}
