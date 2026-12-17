<?php

namespace App\Filament\Resources\MemberReceivablePayments\Actions;

use App\Models\MemberReceivablePayment;
use App\Models\User;
use App\Services\MemberCreditService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/** Batalkan pembayaran salah input (bendahara). Sisa tagihan kembali, jejak pembayaran tetap tersimpan. */
class CancelPaymentAction
{
    public static function make(): Action
    {
        return Action::make('cancelPayment')
            ->label('Batalkan')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('cancel')
            ->visible(fn (MemberReceivablePayment $record): bool => ! $record->isRefund() && $record->status !== MemberReceivablePayment::STATUS_CANCELLED)
            ->modalHeading('Batalkan pembayaran')
            ->modalDescription('Sisa tagihan anggota akan kembali seperti sebelum pembayaran ini. Jurnalnya dibalik.')
            ->schema([
                Textarea::make('reason')
                    ->label('Alasan pembatalan')
                    ->placeholder('Contoh: salah input jumlah, seharusnya Rp 50.000')
                    ->rows(3)
                    ->maxLength(500)
                    ->required(),
            ])
            ->modalSubmitActionLabel('Batalkan pembayaran')
            ->action(function (MemberReceivablePayment $record, array $data, Action $action): void {
                $user = Auth::user();
                abort_unless($user instanceof User, 403);

                try {
                    app(MemberCreditService::class)->cancelPayment($record, $user, (string) $data['reason']);
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Gagal membatalkan')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Pembayaran dibatalkan')->success()->send();
            });
    }
}
