<?php

namespace App\Filament\Resources\ReportingPeriods\Pages;

use App\Filament\Resources\ReportingPeriods\ReportingPeriodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReportingPeriods extends ManageRecords
{
    protected static string $resource = ReportingPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Periode')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Periode Pelaporan'),
        ];
    }
}
