<?php

namespace App\Filament\Resources\ProgramTransactions\Actions;

use App\Models\ProgramTransaction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class RejectProgramTransactionAction
{
  public static function make(): Action
  {
    return Action::make('reject')
      ->label('Tolak')
      ->icon('heroicon-o-x-circle')
      ->color('danger')
      ->visible(fn(Model $record) => $record->confirmation_status === 'pending')
      ->requiresConfirmation()
      ->modalHeading('Tolak Transaksi')
      ->modalDescription(fn(Model $record) => "Apakah Anda yakin ingin menolak transaksi {$record->reference_number}?")
      ->form([
        \Filament\Forms\Components\Textarea::make('rejection_reason')
          ->label('Alasan Penolakan')
          ->required()
          ->rows(3)
          ->placeholder('Masukkan alasan penolakan transaksi...'),
      ])
      ->action(function (ProgramTransaction $record, array $data): void {
        $record->update([
          'confirmation_status' => 'rejected',
          'rejection_reason' => $data['rejection_reason'],
          'processed_by' => Auth::id(),
        ]);

        Notification::make()
          ->title('Transaksi Ditolak')
          ->body("Transaksi {$record->reference_number} ditolak.")
          ->warning()
          ->send();
      });
  }
}
