<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages;

use App\Enums\MonitoringStatus;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\CooperativeMonitoring;
use App\Services\Pimpinan\MonitoringNotificationService;
use App\Support\MonitoringBankOptions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMonitoring extends EditRecord
{
    protected static string $resource = MonitoringResource::class;

    /**
     * Kondisi sebelum disimpan — dipakai untuk menentukan apakah koperasi perlu diberi tahu.
     */
    private bool $wasVisited = false;

    /**
     * @var list<int>
     */
    private array $previousFindingIds = [];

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

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MonitoringBankOptions::hydrateForForm($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = MonitoringBankOptions::resolveForSave($data);
        $data['status'] = CooperativeMonitoring::statusFromVisitDate($data['visit_date'] ?? null)->value;
        $data['follow_up_due_at'] = CooperativeMonitoring::computeFollowUpDueAt($data['lhp_date'] ?? null)
            ?->toDateString();

        return $data;
    }

    protected function beforeSave(): void
    {
        /** @var CooperativeMonitoring $record */
        $record = $this->getRecord();

        $this->wasVisited = $record->status === MonitoringStatus::Sudah;
        $this->previousFindingIds = $record->findings()->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    protected function afterSave(): void
    {
        /** @var CooperativeMonitoring $record */
        $record = $this->getRecord();

        app(MonitoringNotificationService::class)->monitoringSaved($record->refresh(), $this->wasVisited, $this->previousFindingIds);
    }

    protected function getRedirectUrl(): string
    {
        return CooperativeResource::getUrl('view', [
            'record' => $this->getParentRecord(),
        ], shouldGuessMissingParameters: true).'?relation=monitorings';
    }
}
