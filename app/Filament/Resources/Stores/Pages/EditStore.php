<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\Concerns\NormalizesStoreCoordinatesForSave;
use App\Filament\Resources\Stores\StoreResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditStore extends EditRecord
{
    use NormalizesStoreCoordinatesForSave;

    protected static string $resource = StoreResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ($this->record->latitude !== null && $this->record->latitude !== ''
            && $this->record->longitude !== null && $this->record->longitude !== '') {
            $data['location'] = [
                'lat' => (float) $this->record->latitude,
                'lng' => (float) $this->record->longitude,
            ];
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->normalizeStoreCoordinatesForSave($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
