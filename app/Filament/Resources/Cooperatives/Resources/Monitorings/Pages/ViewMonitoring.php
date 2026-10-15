<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages;

use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\CooperativeMonitoring;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMonitoring extends ViewRecord
{
    protected static string $resource = MonitoringResource::class;

    public function getTitle(): string
    {
        /** @var CooperativeMonitoring $record */
        $record = $this->getRecord();

        return 'Detail Monitoring '.($record->reportingPeriod?->label() ?? '');
    }

    public function getSubheading(): ?string
    {
        return $this->getParentRecord()?->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
