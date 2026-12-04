<?php

namespace App\Filament\Resources\PosShifts\Pages;

use App\Filament\Resources\PosShifts\Actions\ForceClosePosShiftAction;
use App\Filament\Resources\PosShifts\Actions\PrintPosShiftReportAction;
use App\Filament\Resources\PosShifts\PosShiftResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPosShift extends ViewRecord
{
    protected static string $resource = PosShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PrintPosShiftReportAction::make()->button()->color('gray'),
            ForceClosePosShiftAction::make()->button(),
        ];
    }

    public function getTitle(): string
    {
        return 'Detail Shift Kasir';
    }
}
