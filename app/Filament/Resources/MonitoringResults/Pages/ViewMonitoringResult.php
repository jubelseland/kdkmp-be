<?php

namespace App\Filament\Resources\MonitoringResults\Pages;

use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Models\CooperativeMonitoring;
use Filament\Resources\Pages\ViewRecord;

class ViewMonitoringResult extends ViewRecord
{
    protected static string $resource = MonitoringResultResource::class;

    public function getTitle(): string
    {
        /** @var CooperativeMonitoring $record */
        $record = $this->getRecord();

        return 'Hasil Monitoring '.($record->reportingPeriod?->label() ?? '');
    }
}
