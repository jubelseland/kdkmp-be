<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use App\Services\OrderLifecycleService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ApproveOrderAction
{
    public static function make(): Action
    {
        return Action::make('approveOrder')
            ->label('Konfirmasi Pesanan')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->modalHeading('Konfirmasi Pesanan')
            ->modalDescription(function (Order $record): string {
                $summary = $record->status === 'pending' ? $record->checkoutSummary() : null;

                if ($summary === null) {
                    return 'Verifikasi bahwa pembayaran sudah diterima dan valid. Setelah dikonfirmasi, status pesanan akan berubah menjadi "Diproses".';
                }

                return 'Dibayar satu kali untuk '.implode(', ', $summary['order_numbers'])
                    .'. Verifikasi bahwa dana yang diterima Rp '.number_format($summary['total_amount'], 0, ',', '.')
                    .'. Semua pesanan tersebut akan berubah menjadi "Diproses".';
            })
            ->visible(
                fn (Model $record): bool => $record->status === 'pending' || $record->status === 'confirmed'
            )
            ->requiresConfirmation()
            ->modalSubmitActionLabel('Konfirmasi')
            ->action(function (Order $record): void {
                try {
                    app(OrderLifecycleService::class)->approveByAdmin($record, Auth::id());

                    Notification::make()
                        ->title('Pesanan Berhasil Dikonfirmasi')
                        ->body("Pesanan {$record->order_number} telah dikonfirmasi dan status berubah menjadi Diproses.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
