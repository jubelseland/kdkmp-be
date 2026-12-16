<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use App\Services\OrderLifecycleService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class RejectOrderAction
{
    public static function make(): Action
    {
        return Action::make('rejectOrder')
            ->label('Tolak Pesanan')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Tolak Pesanan')
            ->modalDescription(function (Order $record): string {
                $summary = $record->checkoutSummary();
                $scope = $summary === null
                    ? 'Pesanan akan dibatalkan'
                    : 'Dibayar satu kali untuk '.implode(', ', $summary['order_numbers']).', sehingga semuanya akan dibatalkan';

                return $scope.' dan stok dikembalikan. Jika dana sudah diterima, kembalikan secara manual kepada anggota.';
            })
            // Selama VA belum dibayar, pesanan batal sendiri saat VA kedaluwarsa.
            ->visible(fn (Order $record): bool => $record->status === 'confirmed'
                || ($record->status === 'pending' && ! $record->hasLiveVirtualAccount()))
            ->schema([
                Textarea::make('reason')
                    ->label('Alasan Penolakan')
                    ->helperText('Ditampilkan kepada anggota.')
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->modalSubmitActionLabel('Tolak Pesanan')
            ->action(function (Order $record, array $data): void {
                try {
                    app(OrderLifecycleService::class)->rejectByAdmin($record, $data['reason'], Auth::id());

                    Notification::make()
                        ->title('Pesanan Ditolak')
                        ->body("Pesanan {$record->order_number} dibatalkan dan stok dikembalikan.")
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
