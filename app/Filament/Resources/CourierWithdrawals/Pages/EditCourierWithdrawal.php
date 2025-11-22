<?php

namespace App\Filament\Resources\CourierWithdrawals\Pages;

use App\Filament\Resources\CourierWithdrawals\CourierWithdrawalResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditCourierWithdrawal extends EditRecord
{
    protected static string $resource = CourierWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
