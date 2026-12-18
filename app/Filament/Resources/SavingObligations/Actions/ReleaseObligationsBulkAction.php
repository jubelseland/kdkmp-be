<?php

namespace App\Filament\Resources\SavingObligations\Actions;

use App\Models\SavingObligation;
use App\Services\NotificationService;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

class ReleaseObligationsBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('release')
            ->label('Tampilkan ke Anggota')
            ->icon('heroicon-o-eye')
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading('Tampilkan Tagihan ke Anggota')
            ->modalDescription('Tagihan yang dipilih akan terlihat oleh anggota. Lanjutkan?')
            ->action(function (Collection $records) {
                $records->each(function (SavingObligation $record) {
                    $record->update(['is_release' => true]);

                    // Send notification to member about new obligation
                    NotificationService::notifyMemberObligationReleased($record->member, $record);
                });

                Notification::make()
                    ->title('Tagihan Ditampilkan')
                    ->body($records->count().' tagihan ditampilkan ke anggota')
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
