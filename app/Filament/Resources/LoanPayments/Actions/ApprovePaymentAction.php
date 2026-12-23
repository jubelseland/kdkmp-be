<?php

namespace App\Filament\Resources\LoanPayments\Actions;

use App\Services\Settlement\LoanPaymentSettlementService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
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
            ->modalDescription(fn (Model $record): string => ($record->loan?->member?->full_name ?? '-')
                .' membayar Rp '.number_format((float) $record->amount, 0, ',', '.')
                .($record->loanSchedule ? ' untuk angsuran ke-'.$record->loanSchedule->installment_number : '')
                .' ('.($record->paymentMethod?->name ?? '-').'). Setujui pembayaran ini?')
            ->modalSubmitActionLabel('Setujui')
            ->visible(fn (Model $record): bool => $record->status === 'pending');
    }

    /**
     * Setujui banyak pembayaran sekaligus; yang gagal dilaporkan dalam satu notifikasi ringkasan.
     */
    public static function makeBulk(): BulkAction
    {
        return BulkAction::make('approve_payments')
            ->label('Setujui Terpilih')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Setujui Pembayaran Terpilih')
            ->modalDescription('Hanya pembayaran berstatus menunggu yang diproses. Yang gagal akan dilaporkan.')
            ->modalSubmitActionLabel('Setujui')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records): void {
                $approved = 0;
                $failures = [];

                foreach ($records->where('status', 'pending') as $payment) {
                    try {
                        app(LoanPaymentSettlementService::class)->confirm($payment, Auth::id());
                        $approved++;
                    } catch (\RuntimeException $e) {
                        $failures[] = $payment->reference_number.': '.$e->getMessage();
                    }
                }

                $notification = Notification::make()
                    ->title($approved.' pembayaran disetujui'.($failures !== [] ? ', '.count($failures).' gagal' : ''))
                    ->body($failures !== [] ? implode("\n", array_slice($failures, 0, 5)) : null);

                ($failures !== [] ? $notification->warning() : $notification->success())->send();
            });
    }
}
