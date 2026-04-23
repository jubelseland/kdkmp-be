<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\Concerns\NormalizesStoreCoordinatesForSave;
use App\Filament\Resources\Stores\StoreResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStore extends CreateRecord
{
    use NormalizesStoreCoordinatesForSave;

    protected static string $resource = StoreResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->normalizeStoreCoordinatesForSave($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Toko Baru';
    }
}
