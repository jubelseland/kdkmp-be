<?php

namespace App\Filament\Resources\MonitoringResults\Pages;

use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use Filament\Resources\Pages\ListRecords;

class ListMonitoringResults extends ListRecords
{
    protected static string $resource = MonitoringResultResource::class;

    /** Breadcrumb dan URL lama diteruskan ke tab di profil koperasi. */
    public function mount(): void
    {
        parent::mount();

        $profileTabUrl = MonitoringResultResource::profileTabUrl();

        if ($profileTabUrl !== null) {
            $this->redirect($profileTabUrl, navigate: true);
        }
    }

    public function getSubheading(): ?string
    {
        return 'Hasil kunjungan monitoring dari Dinas Koperasi, termasuk temuan dan rekomendasi yang perlu ditindaklanjuti.';
    }
}
