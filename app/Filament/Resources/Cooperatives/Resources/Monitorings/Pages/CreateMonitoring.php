<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages;

use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\CooperativeMonitoring;
use App\Services\Pimpinan\MonitoringNotificationService;
use App\Support\MonitoringBankOptions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateMonitoring extends CreateRecord
{
    protected static string $resource = MonitoringResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Catatan Monitoring';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = MonitoringBankOptions::resolveForSave($data);
        $data['status'] = CooperativeMonitoring::statusFromVisitDate($data['visit_date'] ?? null)->value;
        $data['follow_up_due_at'] = CooperativeMonitoring::computeFollowUpDueAt($data['lhp_date'] ?? null)
            ?->toDateString();
        $data['created_by'] = Auth::id();

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var CooperativeMonitoring $record */
        $record = $this->getRecord();

        app(MonitoringNotificationService::class)->monitoringSaved($record, wasVisited: false, previousFindingIds: []);
    }

    protected function getRedirectUrl(): string
    {
        return CooperativeResource::getUrl('view', [
            'record' => $this->getParentRecord(),
        ], shouldGuessMissingParameters: true).'?relation=monitorings';
    }
}
