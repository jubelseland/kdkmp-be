<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\Concerns\NormalizesCooperativeCoordinatesForSave;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateCooperative extends CreateRecord
{
    use NormalizesCooperativeCoordinatesForSave;

    protected static string $resource = CooperativeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $panelId = Filament::getCurrentPanel()?->getId();

        $data['type'] = match ($panelId) {
            'superadmin-umum', 'koperasi' => CooperativeType::Umum->value,
            'superadmin', 'admin' => CooperativeType::KDKMP->value,
            default => CooperativeType::KDKMP->value,
        };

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
