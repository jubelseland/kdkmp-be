<?php

namespace App\Filament\Resources\LoanSchedules\Actions;

use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\PaymentMethod;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class BulkMarkAsPaidAction
{
  public static function make(): BulkAction
  {
    return BulkAction::make('bulk_mark_paid')
      ->label('Set Lunas')
      ->icon('heroicon-o-check-badge')
      ->color('success')
      ->form([
        DatePicker::make('payment_date')
          ->label('Tanggal Pembayaran')
          ->default(now())
          ->required(),

        Select::make('payment_method_id')
          ->label('Metode Pembayaran')
          ->options(PaymentMethod::all()->pluck('name', 'id'))
          ->required()
          ->searchable()
          ->preload(),

        Textarea::make('notes')
          ->label('Catatan Pembayaran')
          ->placeholder('Tambahkan catatan untuk pembayaran...')
          ->maxLength(500)
          ->rows(3),
      ])
      ->action(function (Collection $records, array $data): void {
        $paidCount = 0;
        $alreadyPaidCount = 0;
        $totalAmount = 0;
        $loanIds = [];

        foreach ($records as $record) {
          if ($record->status !== 'paid') {
            // Update schedule status
            $record->update([
              'status' => 'paid',
              'paid_amount' => $record->total_amount,
              'remaining_amount' => 0,
              'paid_date' => $data['payment_date'],
            ]);

            // Create loan payment record
            $payment = LoanPayment::create([
              'cooperative_id' => $record->cooperative_id,
              'loan_id' => $record->loan_id,
              'loan_schedule_id' => $record->id,
              'reference_number' => self::generateReferenceNumber(),
              'amount' => $record->total_amount,
              'payment_date' => $data['payment_date'],
              'payment_method_id' => $data['payment_method_id'],
              'principal_payment' => $record->principal_amount,
              'interest_payment' => $record->interest_amount,
              'status' => 'confirmed',
              'notes' => $data['notes'] ?? null,
              'processed_by' => Auth::id(),
              'processed_at' => now(),
            ]);

            $totalAmount += $record->total_amount;
            $loanIds[] = $record->loan_id;
            $paidCount++;
          } else {
            $alreadyPaidCount++;
          }
        }

        // Update loan status if all schedules are paid
        foreach (array_unique($loanIds) as $loanId) {
          $loan = \App\Models\Loan::find($loanId);
          if ($loan && $loan->loanSchedules()->where('status', '!=', 'paid')->count() === 0) {
            $loan->update(['status' => 'completed']);
          }
        }

        // Show different notifications based on results
        if ($paidCount > 0 && $alreadyPaidCount > 0) {
          // Mixed results
          Notification::make()
            ->title('Schedule Diperbarui')
            ->body("{$paidCount} jadwal angsuran berhasil dilunasi. {$alreadyPaidCount} jadwal sudah lunas sebelumnya. Total: Rp " . number_format($totalAmount, 0, ',', '.'))
            ->warning()
            ->send();
        } elseif ($paidCount > 0) {
          // All new payments
          Notification::make()
            ->title('Schedule Diperbarui')
            ->body("{$paidCount} jadwal angsuran berhasil dilunasi. Total: Rp " . number_format($totalAmount, 0, ',', '.'))
            ->success()
            ->send();
        } else {
          // All already paid
          Notification::make()
            ->title('Tidak Ada Perubahan')
            ->body("Angsuran yang dipilih sudah dilunasi sebelumnya!")
            ->info()
            ->send();
        }
      })
      ->requiresConfirmation()
      ->modalHeading('Set Jadwal Angsuran Lunas')
      ->modalDescription('Apakah Anda yakin ingin menandai jadwal angsuran yang dipilih sebagai lunas?')
      ->modalSubmitActionLabel('Set Lunas');
  }

  private static function generateReferenceNumber(): string
  {
    $cooperativeId = \Filament\Facades\Filament::getTenant()?->id
      ?? \Illuminate\Support\Facades\Auth::user()?->cooperative_id;

    return \App\Helpers\NumberGeneratorMultiTenant::generateLoanPaymentReference($cooperativeId);
  }
}
