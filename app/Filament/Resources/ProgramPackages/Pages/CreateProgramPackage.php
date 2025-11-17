<?php

namespace App\Filament\Resources\ProgramPackages\Pages;

use App\Filament\Resources\ProgramPackages\ProgramPackageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProgramPackage extends CreateRecord
{
    protected static string $resource = ProgramPackageResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Paket Tabungan Baru';
    }
}
