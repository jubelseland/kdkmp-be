<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use App\Services\MemberPaymentPinService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class UnlockMemberPaymentPinAction
{
    public static function make(): Action
    {
        return Action::make('unlock_payment_pin')
            ->label('Buka Kunci PIN')
            ->icon('heroicon-o-lock-open')
            ->color('gray')
            ->authorize(fn (Model $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->visible(fn (Member $record): bool => $record->payment_pin_locked_until?->isFuture() === true)
            ->requiresConfirmation()
            ->modalHeading('Buka Kunci PIN Pembayaran')
            ->modalDescription('PIN anggota tetap sama; hitungan percobaan salah dan kunci dihapus.')
            ->modalSubmitActionLabel('Buka Kunci PIN')
            ->action(function (Member $record): void {
                app(MemberPaymentPinService::class)->unlock($record);

                Notification::make()
                    ->title('Kunci PIN dibuka')
                    ->body("Anggota '{$record->full_name}'.")
                    ->success()
                    ->send();
            });
    }
}
