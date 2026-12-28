<?php

namespace App\Filament\Resources\PosTransactions\Actions;

use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\User;
use App\Services\Consignment\ConsignmentSaleService;
use App\Services\PosRefundService;
use App\Support\ConcurrentUpdate;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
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
                // Pilihan per barang hanya untuk struk yang memuat titipan: titipan kedaluwarsa tidak bisa kembali,
                // tetapi barang lain di struk yang sama tetap bisa.
                Fieldset::make('Jumlah yang dikembalikan')
                    ->columns(1)
                    ->visible(fn (PosTransaction $record): bool => self::canPickItems($record))
                    ->schema(fn (PosTransaction $record): array => self::itemFields($record)),
                Select::make('refund_source')
                    ->label('Uang dikembalikan dari')
                    ->options(fn (PosTransaction $record): array => self::sourceOptions($record))
                    ->helperText(fn (PosTransaction $record): string => $record->paymentMethod?->isMemberCredit()
                        ? 'Belanja kredit ini sudah dibayar. Kelebihan bayarnya dikembalikan tunai dan mengurangi laci yang dipilih.'
                        : 'Shift asal sudah ditutup. Laci yang dipilih akan berkurang sebesar '.(self::canPickItems($record) ? 'barang yang dikembalikan.' : 'total transaksi.'))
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
                    $shiftId = filled($source) && $source !== self::OUTSIDE_DRAWER ? (int) $source : null;
                    $replacement = null;

                    if (self::canPickItems($record)) {
                        $replacement = app(PosRefundService::class)->refundItems(
                            $record,
                            $user,
                            (string) $data['refund_reason'],
                            array_map(intval(...), $data['returned'] ?? []),
                            $shiftId,
                        );
                    } else {
                        app(PosRefundService::class)->refund($record, $user, (string) $data['refund_reason'], $shiftId);
                    }
                } catch (\RuntimeException $e) {
                    Notification::make()
                        ->title('Return tidak bisa diproses')
                        ->body(ConcurrentUpdate::messageFor($e))
                        ->danger()
                        ->send();

                    $action->halt();
                }

                $record->refresh();

                Notification::make()
                    ->title('Return berhasil diproses')
                    ->body($replacement
                        ? self::partialRefundMessage($record, $replacement)
                        : 'Transaksi ditandai Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
                    ->success()
                    ->send();
            });
    }

    /** Kasir hanya disuruh menyerahkan uang yang belum kembali sendiri ke simpanan atau tagihan kredit pembeli. */
    public static function partialRefundMessage(PosTransaction $original, PosTransaction $replacement): string
    {
        $rupiah = fn (float $amount): string => 'Rp '.number_format($amount, 0, ',', '.');
        $returned = $rupiah((float) $original->total_amount - (float) $replacement->total_amount);
        $overpaid = $original->paymentMethod?->isMemberCredit()
            ? (float) MemberReceivablePayment::query()
                ->where('direction', MemberReceivablePayment::DIRECTION_REFUND)
                ->where('method', MemberReceivablePayment::METHOD_CASH)
                ->whereIn('source_receivable_id', MemberReceivable::query()->where('pos_transaction_id', $original->id)->select('id'))
                ->sum('amount')
            : 0.0;

        $money = match (true) {
            (bool) $original->paymentMethod?->isSavingBalance() => "{$returned} sudah kembali ke simpanan pembeli, jadi tidak ada uang yang diserahkan.",
            $overpaid > 0 => "Belanja kreditnya berkurang {$returned}. Kembalikan kelebihan bayarnya {$rupiah($overpaid)} ke pembeli.",
            (bool) $original->paymentMethod?->isMemberCredit() => "Belanja kreditnya berkurang {$returned}, jadi tidak ada uang yang diserahkan.",
            default => "Kembalikan {$returned} ke pembeli.",
        };

        return "{$money} Barang lain pindah ke struk {$replacement->transaction_number}.";
    }

    private static function canPickItems(PosTransaction $record): bool
    {
        return app(ConsignmentSaleService::class)->hasConsignedGoods($record);
    }

    /** @return list<TextInput> */
    private static function itemFields(PosTransaction $record): array
    {
        $blocked = app(ConsignmentSaleService::class)->unreturnableLines($record);

        return $record->details->map(fn (PosTransactionDetail $detail): TextInput => TextInput::make("returned.{$detail->id}")
            ->label($detail->product_name.($detail->unit_label ? " ({$detail->unit_label})" : ''))
            ->integer()
            ->minValue(0)
            ->maxValue($detail->quantity)
            ->default(isset($blocked[$detail->id]) ? 0 : $detail->quantity)
            ->disabled(isset($blocked[$detail->id]))
            ->required()
            ->suffix("dari {$detail->quantity}")
            ->helperText(isset($blocked[$detail->id]) ? 'Sudah lewat tanggal kedaluwarsa dan dibeli lebih dari sehari lalu, jadi tidak bisa dikembalikan.' : null))
            ->all();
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
