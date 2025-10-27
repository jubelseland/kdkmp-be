<?php

namespace App\Filament\Resources\LoanPayments\Actions;

use App\Models\LoanSchedule;
use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ApprovePaymentAction
{
  public static function make(): Action
  {
    return Action::make('approve_payment')
      ->label('Setujui Pembayaran')
      ->icon('heroicon-o-check-badge')
      ->color('success')
      ->action(function (Model $record): void {
        DB::transaction(function () use ($record) {
          // Get the loan schedule
          $schedule = LoanSchedule::find($record->loan_schedule_id);

          if (!$schedule) {
            Notification::make()
              ->title('Error')
              ->body('Jadwal angsuran tidak ditemukan')
              ->danger()
              ->send();
            return;
          }

          // Calculate payment breakdown
          $principalPayment = $schedule->principal_amount;
          $interestPayment = $schedule->interest_amount;
          $lateFeePayment = 0; // No late fee for now

          // Update payment with calculated amounts
          $record->update([
            'status' => 'confirmed',
            'principal_payment' => $principalPayment,
            'interest_payment' => $interestPayment,
            'late_fee_payment' => $lateFeePayment,
            'processed_by' => Auth::id(),
            'processed_at' => now(),
          ]);

          // Update loan schedule
          $schedule->update([
            'paid_amount' => $schedule->paid_amount + $record->amount,
            'remaining_amount' => $schedule->total_amount - ($schedule->paid_amount + $record->amount),
            'status' => 'paid',
            'paid_date' => now()->toDateString(),
          ]);

          // Send notification to member
          NotificationService::notifyMemberLoanPaymentConfirmed($record->loan, $record);
        });

        Notification::make()
          ->title('Pembayaran Disetujui')
          ->body("Pembayaran dengan nomor referensi {$record->reference_number} berhasil disetujui")
          ->success()
          ->send();
      })
      ->requiresConfirmation()
      ->modalHeading('Setujui Pembayaran')
      ->modalDescription('Apakah Anda yakin ingin menyetujui pembayaran ini?')
      ->modalSubmitActionLabel('Setujui')
      ->visible(fn(Model $record): bool => $record->status === 'pending');
  }
}
