<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use App\Services\OrderLifecycleService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class UpdateOrderStatusAction
{
    public static function make(): Action
    {
        return Action::make('update_status')
            ->label('Update Status')
            ->icon('heroicon-o-arrow-path')
            ->color('info')
            ->visible(fn (Model $record) => $record->delivery_type === 'pickup' && $record->status === 'processed')
            ->modalWidth('sm')
            ->form([
                ToggleButtons::make('status')
                    ->label('Status Baru')
                    ->options([
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                    ])
                    ->icons([
                        'completed' => 'heroicon-o-check-circle',
                        'cancelled' => 'heroicon-o-x-circle',
                    ])
                    ->colors([
                        'completed' => 'success',
                        'cancelled' => 'danger',
                    ])
                    ->required()
                    ->inline()
                    ->default(fn (Model $record) => $record->status === 'completed' ? 'completed' : ($record->status === 'cancelled' ? 'cancelled' : null)),

                Textarea::make('notes')
                    ->label('Catatan')
                    ->placeholder('Catatan tambahan (opsional)')
                    ->rows(3)
                    ->visible(fn (callable $get) => $get('status') === 'cancelled'),
            ])
            ->modalHeading('Update Status Pesanan')
            ->modalSubmitActionLabel('Update Status')
            ->action(function (Order $record, array $data): void {
                $oldStatus = $record->status;

                try {
                    $updated = app(OrderLifecycleService::class)->updatePickupStatus(
                        $record,
                        $data,
                        Auth::id(),
                    );

                    $statusLabels = [
                        'processed' => 'Diproses',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                    ];

                    Notification::make()
                        ->title('Status Berhasil Diupdate')
                        ->body(
                            "Status pesanan {$updated->order_number} diubah dari "
                            .($statusLabels[$oldStatus] ?? $oldStatus)
                            .' menjadi '
                            .($statusLabels[$updated->status] ?? $updated->status).'.'
                        )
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
