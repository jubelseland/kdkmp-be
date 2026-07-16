<?php

namespace App\Filament\Resources\ProgramTransactions\Actions;

use App\Models\ProgramTransaction;
use App\Services\Settlement\ProgramTransactionSettlementService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ApproveProgramTransactionAction
{
    public static function make(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (Model $record) => $record->confirmation_status === 'pending')
            ->requiresConfirmation()
            ->modalHeading('Setujui Transaksi')
            ->modalDescription(fn (Model $record) => "Apakah Anda yakin ingin menyetujui transaksi {$record->reference_number} sebesar Rp ".number_format($record->amount, 0, ',', '.').'?')
            ->action(function (ProgramTransaction $record): void {
                try {
                    app(ProgramTransactionSettlementService::class)->approve($record, Auth::id());

                    Notification::make()
                        ->title('Berhasil')
                        ->body("Transaksi {$record->reference_number} disetujui.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
