<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\HealthCategory;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesKkpkkFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Widgets\Widget;

/**
 * Tabel jumlah KDKMP per kategori untuk setiap indikator — indikator mana yang paling bermasalah.
 */
class PimpinanKkpkkIndicatorDistribution extends Widget
{
    use ResolvesKkpkkFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.kkpkk-indicator-distribution';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'rows' => app(KkpkkOverviewService::class)->indicatorDistribution(...$this->kkpkkScope()),
            'categories' => HealthCategory::cases(),
            'indicator' => $this->kkpkkIndicator(),
        ];
    }
}
