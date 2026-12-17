<?php

namespace App\Filament\Resources\SavingObligations\Actions;

use App\Models\SavingObligation;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

class UnreleaseObligationsBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('unrelease')
            ->label('Sembunyikan dari Anggota')
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Sembunyikan Kewajiban dari Anggota')
            ->modalDescription('Apakah Anda yakin ingin menyembunyikan kewajiban yang dipilih dari anggota?')
            ->action(function (Collection $records) {
                $records->each(function (SavingObligation $record) {
                    $record->update(['is_release' => false]);
                });

                Notification::make()
                    ->title('Tagihan Disembunyikan')
                    ->body($records->count().' kewajiban berhasil disembunyikan dari anggota')
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
