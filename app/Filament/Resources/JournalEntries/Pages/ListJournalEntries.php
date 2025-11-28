<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\Actions\CreateOpeningBalanceAction;
use App\Filament\Resources\JournalEntries\Actions\GenerateClosingEntriesAction;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJournalEntries extends ListRecords
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Jurnal')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Jurnal'),
            CreateOpeningBalanceAction::make(),
            GenerateClosingEntriesAction::make(),
        ];
    }
}
