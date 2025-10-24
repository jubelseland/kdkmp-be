<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ApproveMemberAction
{
  public static function make(): Action
  {
    return Action::make('approve')
      ->label('Setujui')
      ->icon('heroicon-o-check-circle')
      ->color('success')
      ->visible(fn(Model $record): bool => $record->membership_status === 'pending')
      ->action(function (Member $record, array $data): void {
        $record->approve(Auth::id());

        Notification::make()
          ->title('Anggota Disetujui')
          ->body("Anggota '{$record->full_name}' telah disetujui dan rekening simpanan telah dibuat")
          ->success()
          ->send();
      })
      ->requiresConfirmation()
      ->modalHeading('Setujui Pendaftaran Anggota')
      ->modalDescription('Apakah Anda yakin ingin menyetujui pendaftaran anggota ini? Rekening simpanan akan dibuat otomatis')
      ->modalSubmitActionLabel('Setujui');
  }
}
