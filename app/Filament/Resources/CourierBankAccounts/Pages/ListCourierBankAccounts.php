<?php

namespace App\Filament\Resources\CourierBankAccounts\Pages;

use App\Filament\Resources\CourierBankAccounts\CourierBankAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourierBankAccounts extends ListRecords
{
    protected static string $resource = CourierBankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
