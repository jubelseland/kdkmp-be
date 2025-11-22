<?php

namespace App\Filament\Resources\CourierWallets\Pages;

use App\Filament\Resources\CourierWallets\CourierWalletResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCourierWallet extends EditRecord
{
    protected static string $resource = CourierWalletResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
