<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Models\JournalEntry;
use App\Services\JournalEntryService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class PostJournalEntryAction
{
  public static function make(): Action
  {
    return Action::make('post')
      ->label('Post Jurnal')
      ->icon('heroicon-o-check-circle')
      ->color('success')
      ->visible(fn(?Model $record = null): bool => $record && $record->status === 'draft')
      ->action(function (JournalEntry $record): void {
        try {
          $service = new JournalEntryService();
          $service->post($record);

          Notification::make()
            ->title('Jurnal Berhasil Di-posting')
            ->body("Jurnal {$record->journal_number} berhasil di-posting.")
            ->success()
            ->send();
        } catch (\Exception $e) {
          Notification::make()
            ->title('Gagal Posting Jurnal')
            ->body($e->getMessage())
            ->danger()
            ->send();
        }
      })
      ->requiresConfirmation()
      ->modalHeading('Post Jurnal')
      ->modalDescription('Apakah Anda yakin ingin mem-posting jurnal ini? Jurnal yang sudah di-posting tidak dapat diedit.')
      ->modalSubmitActionLabel('Post');
  }
}
