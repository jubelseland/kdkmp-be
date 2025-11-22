<?php

namespace App\Filament\Resources\CourierWithdrawals\Pages;

use App\Filament\Resources\CourierWithdrawals\CourierWithdrawalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourierWithdrawals extends ListRecords
{
    protected static string $resource = CourierWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
