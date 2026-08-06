<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\Concerns\NormalizesStoreCoordinatesForSave;
use App\Filament\Resources\Stores\StoreResource;
use App\Services\StoreService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateStore extends CreateRecord
{
    use NormalizesStoreCoordinatesForSave;

    protected static string $resource = StoreResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = $this->normalizeStoreCoordinatesForSave($data);
        $data['cooperative_id'] = $data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id;

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $cooperativeId = (int) ($data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id);

        return app(StoreService::class)
            ->createOrRestore($data, $cooperativeId)
            ->store;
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
