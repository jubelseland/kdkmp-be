<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CompleteLoanAction
{
  public static function make(): Action
  {
    return Action::make('complete')
      ->label('Selesaikan Pinjaman')
      ->icon('heroicon-o-check-badge')
      ->color('success')
      ->visible(fn(Model $record): bool => $record->status === 'active')
      ->form([
        Textarea::make('notes')
          ->label('Catatan Penyelesaian')
          ->placeholder('Tambahkan catatan untuk penyelesaian pinjaman...')
          ->maxLength(500)
          ->rows(3),
      ])
      ->action(function (Loan $record, array $data): void {
        $record->update([
          'status' => 'completed',
          'notes' => $data['notes'] ?? null,
        ]);

        // Update semua schedule yang belum lunas menjadi lunas
        $record->loanSchedules()
          ->where('status', 'pending')
          ->update([
            'status' => 'paid',
            'paid_amount' => DB::raw('total_amount'),
            'remaining_amount' => 0,
            'paid_date' => now(),
          ]);

        Notification::make()
          ->title('Pinjaman Diselesaikan')
          ->body("Pinjaman {$record->loan_number} telah diselesaikan.")
          ->success()
          ->send();
      })
      ->requiresConfirmation()
      ->modalHeading('Selesaikan Pinjaman')
      ->modalDescription('Apakah Anda yakin ingin menyelesaikan pinjaman ini? Semua angsuran akan ditandai sebagai lunas.')
      ->modalSubmitActionLabel('Selesaikan');
  }
}
