<?php

namespace App\Filament\Concerns;

use App\Filament\Navigation\CooperativeHubs;

/**
 * Versi {@see HasHubResourceBreadcrumb} untuk halaman biasa (bukan bagian resource).
 */
trait HasHubPageBreadcrumb
{
    /**
     * @return array<int|string, mixed>
     */
    public function getBreadcrumbs(): array
    {
        $hub = CooperativeHubs::breadcrumb(static::class);

        return $hub === [] ? parent::getBreadcrumbs() : [...$hub, static::getNavigationLabel()];
    }
}
