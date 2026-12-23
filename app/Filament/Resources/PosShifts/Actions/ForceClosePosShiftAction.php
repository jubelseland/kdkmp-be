<?php

namespace App\Filament\Resources\PosShifts\Actions;

use App\Models\PosShift;
use App\Models\User;
use App\Services\PosShiftService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * Pengelola menutup shift yang lupa ditutup kasir. Uang laci dihitung pengelola, dan alasan wajib diisi
 * karena penutupan tidak dilakukan oleh kasir pemilik shift.
 */
class ForceClosePosShiftAction
{
    public static function make(): Action
    {
        return Action::make('force_close_shift')
            ->label('Tutup paksa')
            ->icon('heroicon-o-lock-closed')
            ->color('danger')
            ->authorize('forceClose')
            // Gate::before (mis. super admin) melewati policy, jadi status shift dicek juga di sini.
            ->visible(fn (PosShift $record): bool => $record->isOpen())
            ->modalHeading('Tutup paksa shift kasir')
            ->modalDescription(function (PosShift $record): HtmlString {
                $summary = app(PosShiftService::class)->summarize($record);
                $rupiah = fn (float $amount): string => 'Rp '.number_format($amount, 0, ',', '.');

                return new HtmlString(e("Shift {$record->cashier?->name} sejak {$record->opened_at->format('d/m/Y H:i')}: ")
                    .e("{$summary['transaction_count']} transaksi, uang seharusnya di laci ")
                    .'<strong>'.e($rupiah($summary['expected_cash'])).'</strong>.');
            })
            ->schema([
                TextInput::make('counted_cash')
                    ->label('Uang tunai di laci (hasil hitung)')
                    ->prefix('Rp')
                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                    ->numeric()
                    ->minValue(0)
                    ->required(),
                Textarea::make('closing_note')
                    ->label('Alasan tutup paksa')
                    ->placeholder('Contoh: kasir lupa tutup shift, uang dihitung bendahara')
                    ->rows(3)
                    ->maxLength(1000)
                    ->required(),
            ])
            ->modalSubmitActionLabel('Tutup shift')
            ->action(function (PosShift $record, array $data, Action $action): void {
                $user = Auth::user();
                if (! $user instanceof User) {
                    abort(403);
                }

                try {
                    app(PosShiftService::class)->close(
                        $record,
                        $user,
                        (float) $data['counted_cash'],
                        '[Ditutup paksa oleh '.$user->name.'] '.trim((string) $data['closing_note']),
                    );
                } catch (\RuntimeException $e) {
                    Notification::make()
                        ->title('Shift tidak bisa ditutup')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }

                $record->refresh();

                Notification::make()
                    ->title('Shift ditutup')
                    ->body('Selisih kas: Rp '.number_format((float) $record->cash_difference, 0, ',', '.'))
                    ->success()
                    ->send();
            });
    }
}
