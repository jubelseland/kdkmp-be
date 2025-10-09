<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\SavingTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSavingType extends CreateRecord
{
    protected static string $resource = SavingTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
