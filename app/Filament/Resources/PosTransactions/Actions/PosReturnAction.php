<?php

namespace App\Filament\Resources\PosTransactions\Actions;

use App\Models\PosTransaction;
use App\Models\User;
use App\Services\PosReturnService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Aksi return transaksi POS (dipakai di tabel dan halaman detail).
 * Stok/FIFO dan jurnal pembalik diproses oleh PosReturnService melalui observer secara idempotent.
 */
class PosReturnAction
{
    public static function make(): Action
    {
        return Action::make('mark_as_refunded')
            ->label('Proses Return')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->visible(fn (PosTransaction $record): bool => $record->status === 'completed')
            ->authorize(fn (PosTransaction $record): bool => Auth::user()?->can('refund', $record) ?? false)
            ->form([
                Textarea::make('refund_reason')
                    ->label('Alasan Return')
                    ->placeholder('Contoh: Barang rusak / salah input / transaksi dibatalkan pelanggan')
                    ->rows(4)
                    ->required()
                    ->maxLength(1000),
            ])
            ->modalHeading('Proses Return Transaksi POS')
            ->modalDescription('Status transaksi akan diubah menjadi Dikembalikan, stok dan jurnal pembalik akan diproses otomatis.')
            ->action(function (PosTransaction $record, array $data, Action $action): void {
                $user = Auth::user();

                if (! $user instanceof User || ! $user->can('refund', $record)) {
                    abort(403);
                }

                try {
                    app(PosReturnService::class)->refund(
                        $record,
                        $user,
                        (string) ($data['refund_reason'] ?? ''),
                    );
                } catch (RuntimeException $e) {
                    Notification::make()
                        ->title('Return tidak bisa diproses')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }

                Notification::make()
                    ->title('Return berhasil diproses')
                    ->body('Transaksi ditandai Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
                    ->success()
                    ->send();
            });
    }
}
