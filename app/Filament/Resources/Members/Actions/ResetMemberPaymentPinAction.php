<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use App\Services\MemberPaymentPinService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ResetMemberPaymentPinAction
{
    public static function make(): Action
    {
        return Action::make('reset_payment_pin')
            ->label('Reset PIN Pembayaran')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->authorize(fn (Model $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->visible(fn (Member $record): bool => $record->payment_pin !== null)
            ->requiresConfirmation()
            ->modalHeading('Reset PIN Pembayaran')
            ->modalDescription('PIN anggota dihapus. Anggota harus mengatur PIN baru dengan password akunnya sebelum bisa membayar dengan saldo simpanan.')
            ->modalSubmitActionLabel('Reset PIN Pembayaran')
            ->action(function (Member $record): void {
                app(MemberPaymentPinService::class)->clear($record);

                Notification::make()
                    ->title('PIN direset')
                    ->body("Anggota '{$record->full_name}'.")
                    ->success()
                    ->send();
            });
    }
}
