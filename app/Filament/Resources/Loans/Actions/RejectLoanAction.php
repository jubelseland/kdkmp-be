<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class RejectLoanAction
{
  public static function make(): Action
  {
    return Action::make('reject')
      ->label('Tolak Pinjaman')
      ->icon('heroicon-o-x-circle')
      ->color('danger')
      ->visible(fn(Model $record): bool => $record->status === 'pending')
      ->form([
        Textarea::make('notes')
          ->label('Alasan Penolakan')
          ->placeholder('Berikan alasan penolakan pinjaman...')
          ->required()
          ->maxLength(500)
          ->rows(3),
      ])
      ->action(function (Loan $record, array $data): void {
        $record->update([
          'status' => 'rejected',
          'notes' => $data['notes'],
        ]);

        Notification::make()
          ->title('Pinjaman Ditolak')
          ->body("Pinjaman {$record->loan_number} telah ditolak.")
          ->warning()
          ->send();
      })
      ->requiresConfirmation()
      ->modalHeading('Tolak Pinjaman')
      ->modalDescription('Apakah Anda yakin ingin menolak pinjaman ini?')
      ->modalSubmitActionLabel('Tolak');
  }
}
