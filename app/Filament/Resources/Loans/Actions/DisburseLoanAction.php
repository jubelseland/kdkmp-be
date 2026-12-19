<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use App\Services\LoanAdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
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
            ->visible(fn (Model $record): bool => $record->status === 'approved')
            ->form([
                DatePicker::make('disbursement_date')
                    ->label('Tanggal Pencairan')
                    ->default(now())
                    ->required(),
                Select::make('disbursement_method')
                    ->label('Metode Pencairan')
                    ->options([
                        'cash' => 'Tunai',
                        'transfer' => 'Transfer',
                    ])
                    ->default('cash')
                    ->required(),
            ])
            ->action(function (Loan $record, array $data): void {
                try {
                    app(LoanAdminService::class)->disburse($record, $data);

                    Notification::make()
                        ->title('Pinjaman Dicairkan')
                        ->body("Pinjaman {$record->loan_number} berhasil dicairkan dan jadwal angsuran telah dibuat")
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
            ->modalHeading('Cairkan Pinjaman')
            ->modalDescription(function (Loan $record): string {
                $fees = (float) $record->admin_fee + (float) $record->provision_fee + (float) $record->other_fee;
                $received = max(0, (float) $record->amount - $fees);

                return $record->member?->full_name.': pokok Rp '.number_format((float) $record->amount, 0, ',', '.')
                    .', biaya Rp '.number_format($fees, 0, ',', '.')
                    .', diterima anggota Rp '.number_format($received, 0, ',', '.')
                    .'. Jadwal angsuran dibuat otomatis setelah dicairkan.';
            })
            ->modalSubmitActionLabel('Cairkan');
    }
}
