<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Services\SavingTypeService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateSavingType extends CreateRecord
{
    protected static string $resource = SavingTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Jenis Simpanan Baru';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['cooperative_id'] = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $cooperativeId = (int) ($data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id);

        return app(SavingTypeService::class)
            ->createOrRestore($data, $cooperativeId)
            ->savingType;
    }
}
