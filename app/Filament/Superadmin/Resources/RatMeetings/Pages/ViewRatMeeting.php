<?php

namespace App\Filament\Superadmin\Resources\RatMeetings\Pages;

use App\Filament\Superadmin\Resources\RatMeetings\RatMeetingResource;
use App\Models\RatMeeting;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewRatMeeting extends ViewRecord
{
    protected static string $resource = RatMeetingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('minutes')
                ->label('Berita Acara (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->visible(fn (RatMeeting $record): bool => $record->isRatified())
                ->url(fn (RatMeeting $record): string => route('rat-meetings.minutes', $record), shouldOpenInNewTab: true),
        ];
    }
}
