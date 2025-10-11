<?php

namespace App\Filament\Resources\SavingObligations\Pages;

use App\Filament\Resources\SavingObligations\SavingObligationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSavingObligation extends CreateRecord
{
    protected static string $resource = SavingObligationResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
