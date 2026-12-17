<?php

namespace App\Filament\Resources\PosTransactions\Actions;

use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\User;
use App\Services\PosRefundService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class RefundPosTransactionAction
{
    /** Pilihan sumber uang selain laci shift yang sedang terbuka. */
    private const OUTSIDE_DRAWER = 'outside';

    public static function make(): Action
    {
        return Action::make('mark_as_refunded')
            ->label('Return')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->authorize('refund')
            ->visible(fn (PosTransaction $record): bool => $record->isCompleted())
            ->modalHeading('Proses Return Transaksi POS')
            ->modalDescription('Status transaksi akan diubah menjadi Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
            ->schema([
                Select::make('refund_source')
                    ->label('Uang dikembalikan dari')
                    ->options(fn (PosTransaction $record): array => self::sourceOptions($record))
                    ->helperText(fn (PosTransaction $record): string => $record->paymentMethod?->isMemberCredit()
                        ? 'Belanja kredit ini sudah dilunasi tunai. Laci yang dipilih akan berkurang sebesar uang yang sudah dibayar.'
                        : 'Shift asal sudah ditutup. Laci yang dipilih akan berkurang sebesar total transaksi.')
                    ->visible(fn (PosTransaction $record): bool => app(PosRefundService::class)->needsRefundSource($record))
                    ->required(),
                Textarea::make('refund_reason')
                    ->label('Alasan Return')
                    ->placeholder('Contoh: Barang rusak / salah input / transaksi dibatalkan pelanggan')
                    ->rows(4)
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (PosTransaction $record, array $data, Action $action): void {
                $user = Auth::user();
                if (! $user instanceof User) {
                    abort(403);
                }

                $source = $data['refund_source'] ?? null;

                try {
                    app(PosRefundService::class)->refund(
                        $record,
                        $user,
                        (string) $data['refund_reason'],
                        filled($source) && $source !== self::OUTSIDE_DRAWER ? (int) $source : null,
                    );
                } catch (\RuntimeException $e) {
                    Notification::make()
                        ->title('Return tidak bisa diproses')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }

                $record->refresh();

                Notification::make()
                    ->title('Return berhasil diproses')
                    ->body('Transaksi ditandai Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<int|string, string>
     */
    private static function sourceOptions(PosTransaction $record): array
    {
        $shifts = PosShift::query()
            ->open()
            ->where('cooperative_id', $record->cooperative_id)
            ->with('cashier')
            ->orderBy('opened_at')
            ->get()
            ->mapWithKeys(fn (PosShift $shift): array => [
                $shift->id => 'Laci '.($shift->cashier?->name ?? 'kasir').' (shift '.$shift->opened_at->format('d/m H:i').')',
            ])
            ->all();

        return $shifts + [self::OUTSIDE_DRAWER => 'Di luar laci kasir (mis. kas bendahara)'];
    }
}
