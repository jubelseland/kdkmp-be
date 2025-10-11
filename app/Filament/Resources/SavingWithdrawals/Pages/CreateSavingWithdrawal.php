<?php

namespace App\Filament\Resources\SavingWithdrawals\Pages;

use App\Filament\Resources\SavingWithdrawals\SavingWithdrawalResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSavingWithdrawal extends CreateRecord
{
    protected static string $resource = SavingWithdrawalResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
