<?php

namespace App\Filament\Concerns;

use App\Filament\Navigation\CooperativeHubs;

/**
 * Untuk halaman resource yang dibuka dari halaman kartu: remah roti diawali halaman kartunya,
 * sehingga bisa dipakai untuk kembali.
 */
trait HasHubResourceBreadcrumb
{
    /**
     * @return array<string>
     */
    public function getResourceBreadcrumbs(): array
    {
        return [
            ...CooperativeHubs::breadcrumb(static::getResource()),
            ...parent::getResourceBreadcrumbs(),
        ];
    }
}
