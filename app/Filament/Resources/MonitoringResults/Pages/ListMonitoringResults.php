<?php

namespace App\Filament\Resources\MonitoringResults\Pages;

use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use Filament\Resources\Pages\ListRecords;

class ListMonitoringResults extends ListRecords
{
    protected static string $resource = MonitoringResultResource::class;

    public function getSubheading(): ?string
    {
        return 'Hasil kunjungan monitoring dari Dinas Koperasi, termasuk temuan dan rekomendasi yang perlu ditindaklanjuti.';
    }
}
