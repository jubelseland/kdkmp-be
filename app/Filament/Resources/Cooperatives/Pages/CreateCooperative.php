<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Filament\Resources\Cooperatives\CooperativeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCooperative extends CreateRecord
{
    protected static string $resource = CooperativeResource::class;

    public function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Koperasi Baru';
    }
}
