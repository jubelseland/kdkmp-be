<?php

namespace App\Filament\Resources\CourierWallets\Pages;

use App\Filament\Resources\CourierWallets\CourierWalletResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourierWallets extends ListRecords
{
    protected static string $resource = CourierWalletResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
