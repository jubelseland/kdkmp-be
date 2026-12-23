<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use App\Services\LoanAdminService;
use App\Support\CurrencyInputHelper;
use App\Support\LoanScheduleCalculator;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
            ->fillForm(fn (Loan $record): array => ['approved_amount' => (float) $record->amount])
            ->form([
                TextInput::make('approved_amount')
                    ->label('Jumlah Disetujui')
                    ->prefix('Rp')
                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                    ->numeric()
                    ->required()
                    ->helperText(fn (Loan $record): string => 'Diajukan Rp '.number_format((float) $record->amount, 0, ',', '.').'. Boleh diturunkan, tidak boleh dinaikkan. Biaya dan total pinjaman dihitung ulang.'),
                Textarea::make('notes')
                    ->label('Catatan Persetujuan (opsional)')
                    ->placeholder('Contoh: disetujui sebagian sesuai kemampuan bayar')
                    ->maxLength(500)
                    ->rows(2),
            ])
            ->action(function (Loan $record, array $data): void {
                try {
                    $loan = app(LoanAdminService::class)->approve(
                        $record,
                        CurrencyInputHelper::parseRupiah($data['approved_amount'] ?? null) ?: null,
                        $data['notes'] ?? null,
                    );

                    Notification::make()
                        ->title('Pinjaman Disetujui')
                        ->body("Pinjaman {$record->loan_number} disetujui sebesar Rp ".number_format((float) $loan->amount, 0, ',', '.').($loan->isAmountCorrected() ? ' (dikoreksi dari Rp '.number_format((float) $loan->requested_amount, 0, ',', '.').').' : '.'))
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
