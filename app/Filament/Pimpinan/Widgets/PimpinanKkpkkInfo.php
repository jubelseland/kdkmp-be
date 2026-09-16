<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Widgets\Widget;

class PimpinanKkpkkInfo extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.kkpkk-info';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'reference' => app(KkpkkOverviewService::class)->reference(),
        ];
    }
}
