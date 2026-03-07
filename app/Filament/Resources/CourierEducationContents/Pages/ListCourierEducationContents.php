<?php

namespace App\Filament\Resources\CourierEducationContents\Pages;

use App\Filament\Resources\CourierEducationContents\CourierEducationContentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourierEducationContents extends ListRecords
{
    protected static string $resource = CourierEducationContentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle'),
        ];
    }
}
