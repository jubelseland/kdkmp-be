<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class DisburseLoanAction
{
  public static function make(): Action
  {
    return Action::make('disburse')
      ->label('Cairkan Pinjaman')
      ->icon('heroicon-o-banknotes')
      ->color('info')
      ->visible(fn(Model $record): bool => $record->status === 'approved')
      ->form([
        DatePicker::make('disbursement_date')
          ->label('Tanggal Pencairan')
          ->default(now())
          ->required(),
        \Filament\Forms\Components\Select::make('disbursement_method')
          ->label('Metode Pencairan')
          ->options([
            'cash' => 'Tunai',
            'transfer' => 'Transfer',
          ])
          ->default('cash')
          ->required(),
      ])
      ->action(function (Loan $record, array $data): void {
        $record->update([
          'status' => 'active',
          'disbursement_date' => $data['disbursement_date'],
          'disbursement_method' => $data['disbursement_method'] ?? 'cash',
        ]);

        // Schedule akan di-generate otomatis oleh observer

        Notification::make()
          ->title('Pinjaman Dicairkan')
          ->body("Pinjaman {$record->loan_number} berhasil dicairkan dan jadwal angsuran telah dibuat")
          ->success()
          ->send();
      })
      ->requiresConfirmation()
      ->modalHeading('Cairkan Pinjaman')
      ->modalDescription('Apakah Anda yakin ingin mencairkan pinjaman ini? Jadwal angsuran akan dibuat otomatis')
      ->modalSubmitActionLabel('Cairkan');
  }
}
