<?php

namespace App\Filament\Resources\LoanPayments\Actions;

use App\Services\Settlement\LoanPaymentSettlementService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ApprovePaymentAction
{
    public static function make(): Action
    {
        return Action::make('approve_payment')
            ->label('Setujui Pembayaran')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->action(function (Model $record): void {
                try {
                    app(LoanPaymentSettlementService::class)->confirm($record, Auth::id());
                } catch (\RuntimeException $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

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
            ->visible(fn (Model $record): bool => $record->status === 'pending');
    }
}
