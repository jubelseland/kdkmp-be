<?php

namespace App\Filament\Resources\MemberResignations\Pages;

use App\Filament\Resources\MemberResignations\MemberResignationResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Notifications\Notification;

class EditMemberResignation extends EditRecord
{
    protected static string $resource = MemberResignationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn() => $this->record->status === 'pending'),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Prevent editing if status is not pending
        if ($this->record->status !== 'pending') {
            Notification::make()
                ->title('Tidak Dapat Mengubah')
                ->body('Pengajuan yang sudah disetujui atau ditolak tidak dapat diubah')
                ->warning()
                ->send();

            $this->halt();
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
