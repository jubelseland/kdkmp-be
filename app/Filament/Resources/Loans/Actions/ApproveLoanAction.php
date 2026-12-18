<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use App\Services\LoanAdminService;
use App\Support\CurrencyInputHelper;
use App\Support\LoanScheduleCalculator;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class ApproveLoanAction
{
    public static function make(): Action
    {
        return Action::make('approve')
            ->label('Setujui Pinjaman')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (Model $record): bool => $record->status === 'pending')
            ->action(function (Loan $record): void {
                try {
                    app(LoanAdminService::class)->approve($record);

                    Notification::make()
                        ->title('Pinjaman Disetujui')
                        ->body("Pinjaman {$record->loan_number} berhasil disetujui.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            })
            ->requiresConfirmation()
            ->modalHeading('Setujui Pinjaman')
            ->modalDescription(fn (Loan $record): string => $record->member?->full_name.' mengajukan Rp '.number_format((float) $record->amount, 0, ',', '.')
                .' selama '.$record->term_months.' bulan (bunga '.CurrencyInputHelper::formatPercent($record->interest_rate).'% per bulan, angsuran Rp '
                .number_format(LoanScheduleCalculator::totals((float) $record->amount, (int) $record->term_months, (float) $record->interest_rate)['monthly_payment'], 0, ',', '.').'). Setujui pinjaman ini?')
            ->modalSubmitActionLabel('Setujui');
    }
}
