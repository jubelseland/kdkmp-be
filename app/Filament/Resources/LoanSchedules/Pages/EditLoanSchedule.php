<?php

namespace App\Filament\Resources\LoanSchedules\Pages;

use App\Filament\Resources\LoanSchedules\LoanScheduleResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditLoanSchedule extends EditRecord
{
    protected static string $resource = LoanScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
