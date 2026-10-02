<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages;

use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\CooperativeMonitoring;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMonitoring extends EditRecord
{
    protected static string $resource = MonitoringResource::class;

    public function getTitle(): string
    {
        return 'Ubah Catatan Monitoring';
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['follow_up_due_at'] = CooperativeMonitoring::computeFollowUpDueAt($data['lhp_date'] ?? null)
            ?->toDateString();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return CooperativeResource::getUrl('view', [
            'record' => $this->getParentRecord(),
        ], shouldGuessMissingParameters: true).'?relation=monitorings';
    }
}
