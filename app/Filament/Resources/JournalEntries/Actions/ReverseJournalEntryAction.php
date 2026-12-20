<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Models\JournalEntry;
use App\Services\JournalEntryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class ReverseJournalEntryAction
{
    public static function make(): Action
    {
        return Action::make('reverse')
            ->label('Reverse Jurnal')
            ->icon('heroicon-o-arrow-path')
            ->color('danger')
            ->visible(fn (Model $record): bool => $record->canBeReversed())
            ->form([
                Textarea::make('reason')
                    ->label('Alasan Reverse')
                    ->placeholder('Masukkan alasan mengapa jurnal ini perlu di-reverse...')
                    ->maxLength(500)
                    ->rows(3)
                    ->helperText('Alasan reverse akan dicatat di jurnal pembalik yang dibuat.'),
            ])
            ->action(function (JournalEntry $record, array $data): void {
                try {
                    $service = new JournalEntryService;
                    $reverseJournal = $service->reverse($record, $data['reason'] ?? null);

                    Notification::make()
                        ->title('Jurnal Berhasil Di-reverse')
                        ->body("Jurnal {$record->journal_number} berhasil di-reverse. Jurnal pembalik {$reverseJournal->journal_number} telah dibuat dan langsung diposting.")
                        ->success()
                        ->send();
                } catch (\Exception $e) {
                    Notification::make()
                        ->title('Gagal Reverse Jurnal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            })
            ->requiresConfirmation()
            ->modalHeading('Reverse Jurnal')
            ->modalDescription('Apakah Anda yakin ingin me-reverse jurnal ini? Jurnal pembalik akan dibuat dan langsung diposting, sehingga pengaruh jurnal ini di laporan menjadi nol.')
            ->modalSubmitActionLabel('Reverse');
    }
}
