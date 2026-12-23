<?php

namespace App\Filament\Resources\RatMeetings\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\RatMeetings\RatMeetingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRatMeetings extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = RatMeetingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Rapat')
                ->icon('heroicon-o-plus-circle'),
        ];
    }
}
