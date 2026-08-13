<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use App\Services\LoanAdminService;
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
            ->modalDescription('Apakah Anda yakin ingin menyetujui pinjaman ini?')
            ->modalSubmitActionLabel('Setujui');
    }
}
