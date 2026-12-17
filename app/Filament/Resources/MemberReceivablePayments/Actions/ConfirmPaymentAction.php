<?php

namespace App\Filament\Resources\MemberReceivablePayments\Actions;

use App\Models\MemberReceivablePayment;
use App\Models\User;
use App\Services\MemberCreditService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/** Konfirmasi transfer yang sudah masuk rekening koperasi; baru saat ini tagihan berkurang. */
class ConfirmPaymentAction
{
    public static function make(): Action
    {
        return Action::make('confirmPayment')
            ->label('Konfirmasi')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize('confirm')
            ->visible(fn (MemberReceivablePayment $record): bool => $record->status === MemberReceivablePayment::STATUS_PENDING)
            ->requiresConfirmation()
            ->modalHeading('Konfirmasi transfer')
            ->modalDescription(fn (MemberReceivablePayment $record): string => 'Pastikan Rp '.number_format((float) $record->amount, 0, ',', '.')
                ." (ref. {$record->reference}) sudah masuk rekening koperasi.")
            ->modalSubmitActionLabel('Dana sudah masuk')
            ->action(function (MemberReceivablePayment $record, Action $action): void {
                $user = Auth::user();
                abort_unless($user instanceof User, 403);

                try {
                    app(MemberCreditService::class)->confirmPayment($record, $user);
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Gagal konfirmasi')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Transfer dikonfirmasi')->success()->send();
            });
    }
}
