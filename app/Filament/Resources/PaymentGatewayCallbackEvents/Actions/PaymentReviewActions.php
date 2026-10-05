<?php

namespace App\Filament\Resources\PaymentGatewayCallbackEvents\Actions;

use App\Models\PaymentGatewayCallbackEvent;
use App\Services\PaymentGateway\PaymentReviewService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Aksi tindak lanjut antrean pembayaran (dipakai di tabel dan halaman detail).
 */
class PaymentReviewActions
{
    /**
     * @return array<int, Action>
     */
    public static function all(): array
    {
        return [self::settle(), self::markRefunded(), self::dismiss()];
    }

    public static function settle(): Action
    {
        return Action::make('settlePaymentReview')
            ->label('Settle Ulang')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (PaymentGatewayCallbackEvent $record): bool => app(PaymentReviewService::class)->canSettle($record))
            ->authorize(fn (PaymentGatewayCallbackEvent $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->requiresConfirmation()
            ->modalHeading('Settle ulang pembayaran')
            ->modalDescription('Transaksi yang dibatalkan akan diaktifkan kembali dan dikonfirmasi memakai dana yang sudah diterima BTN. Ditolak otomatis bila tagihan sudah dibayar lewat transaksi lain.')
            ->schema([
                Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(1000),
            ])
            ->action(self::run(fn (PaymentGatewayCallbackEvent $record, array $data) => app(PaymentReviewService::class)
                ->settle($record, Auth::user(), $data['notes'] ?? null), 'Pembayaran berhasil di-settle'));
    }

    public static function markRefunded(): Action
    {
        return Action::make('refundPaymentReview')
            ->label('Tandai Sudah Direfund')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('info')
            ->visible(fn (PaymentGatewayCallbackEvent $record): bool => $record->needsReview())
            ->authorize(fn (PaymentGatewayCallbackEvent $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->modalHeading('Tandai pembayaran sudah direfund')
            ->modalDescription('Gunakan setelah dana dikembalikan ke anggota di luar sistem (transfer manual dari rekening koperasi).')
            ->schema([
                Textarea::make('notes')
                    ->label('Catatan refund')
                    ->helperText('Contoh: tanggal transfer, rekening tujuan, nomor referensi.')
                    ->required()
                    ->rows(3)
                    ->maxLength(1000),
            ])
            ->action(self::run(fn (PaymentGatewayCallbackEvent $record, array $data) => app(PaymentReviewService::class)
                ->markRefunded($record, Auth::user(), $data['notes']), 'Pembayaran ditandai sudah direfund'));
    }

    public static function dismiss(): Action
    {
        return Action::make('dismissPaymentReview')
            ->label('Tutup')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('gray')
            ->visible(fn (PaymentGatewayCallbackEvent $record): bool => $record->needsReview())
            ->authorize(fn (PaymentGatewayCallbackEvent $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->modalHeading('Tutup tinjauan pembayaran')
            ->modalDescription('Gunakan bila pembayaran sudah ditangani dengan cara lain dan tidak perlu tindakan.')
            ->schema([
                Textarea::make('notes')->label('Alasan')->required()->rows(3)->maxLength(1000),
            ])
            ->action(self::run(fn (PaymentGatewayCallbackEvent $record, array $data) => app(PaymentReviewService::class)
                ->dismiss($record, Auth::user(), $data['notes']), 'Tinjauan pembayaran ditutup'));
    }

    private static function run(Closure $callback, string $successTitle): Closure
    {
        return function (PaymentGatewayCallbackEvent $record, array $data, Action $action) use ($callback, $successTitle): void {
            try {
                $callback($record, $data);
            } catch (RuntimeException $e) {
                Notification::make()->title('Gagal')->body($e->getMessage())->danger()->send();
                $action->halt();
            }

            Notification::make()->title($successTitle)->success()->send();
        };
    }
}
