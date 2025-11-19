<?php

namespace App\Filament\Resources\ProgramTransactions\Actions;

use App\Models\ProgramAccount;
use App\Models\ProgramTransaction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ApproveProgramTransactionAction
{
  public static function make(): Action
  {
    return Action::make('approve')
      ->label('Setujui')
      ->icon('heroicon-o-check-circle')
      ->color('success')
      ->visible(fn(Model $record) => $record->confirmation_status === 'pending')
      ->requiresConfirmation()
      ->modalHeading('Setujui Transaksi')
      ->modalDescription(fn(Model $record) => "Apakah Anda yakin ingin menyetujui transaksi {$record->reference_number} sebesar Rp " . number_format($record->amount, 0, ',', '.') . '?')
      ->action(function (ProgramTransaction $record): void {
        self::approve($record);
      });
  }

  protected static function approve(ProgramTransaction $transaction): void
  {
    DB::transaction(function () use ($transaction) {
      /** @var ProgramAccount|null $account */
      $account = ProgramAccount::whereKey($transaction->program_account_id)->lockForUpdate()->first();
      if (!$account) {
        Notification::make()
          ->title('Gagal')
          ->body('Rekening tabungan tidak ditemukan.')
          ->danger()
          ->send();
        return;
      }

      $balanceBefore = $account->balance;

      $transaction->update([
        'confirmation_status' => 'confirmed',
        'processed_by' => Auth::id(),
        'balance_before' => $transaction->balance_before ?? $balanceBefore,
      ]);

      $newBalance = self::applyAmountToAccount($account, $transaction, direction: 'apply');

      $transaction->update([
        'balance_after' => $newBalance,
      ]);

      if ($transaction->programObligation) {
        $transaction->programObligation->updatePaidAmount();
      }

      if (
        $transaction->transaction_type === 'deposit'
        && $account->fresh()->balance >= $account->target_amount
        && $account->status === 'saving'
      ) {
        $account->update(['status' => 'target_reached']);
      }

      Notification::make()
        ->title('Berhasil')
        ->body("Transaksi {$transaction->reference_number} disetujui.")
        ->success()
        ->send();
    });
  }

  protected static function applyAmountToAccount(ProgramAccount $account, ProgramTransaction $transaction, string $direction = 'apply'): float
  {
    $amount = $transaction->amount;

    if ($direction === 'rollback') {
      $amount = -$amount;
    }

    switch ($transaction->transaction_type) {
      case 'deposit':
        $account->increment('balance', $amount);
        break;
      case 'withdrawal':
      case 'booking':
        $account->decrement('balance', $amount);
        break;
      case 'refund':
        $account->increment('balance', $amount);
        break;
    }

    $account->refresh();

    return $account->balance;
  }
}
