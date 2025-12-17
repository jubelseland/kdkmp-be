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
      ->label('Release ke Anggota')
      ->icon('heroicon-o-eye')
      ->color('info')
      ->requiresConfirmation()
      ->modalHeading('Release Kewajiban ke Anggota')
      ->modalDescription('Apakah Anda yakin ingin merilis kewajiban yang dipilih agar terlihat oleh anggota?')
      ->action(function (Collection $records) {
        $records->each(function (SavingObligation $record) {
          $record->update(['is_release' => true]);

          // Send notification to member about new obligation
          NotificationService::notifyMemberObligationReleased($record->member, $record);
        });

        Notification::make()
          ->title('Release Berhasil')
          ->body($records->count() . ' kewajiban berhasil dirilis ke anggota')
          ->success()
          ->send();
      })
      ->deselectRecordsAfterCompletion();
  }
}
