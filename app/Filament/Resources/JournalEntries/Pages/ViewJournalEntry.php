<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\Actions\PostJournalEntryAction;
use App\Filament\Resources\JournalEntries\Actions\ReverseJournalEntryAction;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\JournalEntries\Schemas\JournalEntryInfolist;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewJournalEntry extends ViewRecord
{
  protected static string $resource = JournalEntryResource::class;

  protected function getHeaderActions(): array
  {
    return [
      PostJournalEntryAction::make(),
      ReverseJournalEntryAction::make(),
      EditAction::make()
        ->visible(fn() => $this->record->status === 'draft'),
    ];
  }

  public function infolist(Schema $schema): Schema
  {
    return JournalEntryInfolist::configure($schema);
  }
}
