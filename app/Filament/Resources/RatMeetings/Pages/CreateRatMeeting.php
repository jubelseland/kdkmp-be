<?php

namespace App\Filament\Resources\RatMeetings\Pages;

use App\Enums\RatMeetingStatus;
use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\RatMeetings\RatMeetingResource;
use App\Services\RatAgendaService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateRatMeeting extends CreateRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = RatMeetingResource::class;

    public function getTitle(): string
    {
        return 'Buat Rapat Anggota';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['cooperative_id'] = (int) (Filament::getTenant()?->id ?? Auth::user()?->cooperative_id);
        $data['status'] = RatMeetingStatus::Draft;

        return $data;
    }

    protected function afterCreate(): void
    {
        app(RatAgendaService::class)->createDefaultAgenda($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
