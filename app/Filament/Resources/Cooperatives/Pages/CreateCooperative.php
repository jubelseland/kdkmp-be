<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\Concerns\NormalizesCooperativeCoordinatesForSave;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Support\UserDirectory;
use Filament\Resources\Pages\CreateRecord;

class CreateCooperative extends CreateRecord
{
    use NormalizesCooperativeCoordinatesForSave;

    protected static string $resource = CooperativeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = (UserDirectory::managedCooperativeType() ?? CooperativeType::KDKMP)->value;

        return $this->normalizeCooperativeCoordinatesForSave($data);
    }

    public function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Koperasi Baru';
    }
}
