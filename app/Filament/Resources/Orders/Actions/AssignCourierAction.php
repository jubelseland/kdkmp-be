<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Courier;
use App\Models\Order;
use App\Services\CourierAutoAssignService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class AssignCourierAction
{
    public static function make(): Action
    {
        return Action::make('assignCourier')
            ->label('Assign Driver')
            ->icon('heroicon-o-truck')
            ->color('info')
            ->form([
                Select::make('courier_id')
                    ->label('Pilih Driver')
                    ->relationship(
                        'courier',
                        'name',
                        modifyQueryUsing: function ($query, $livewire) {
                            // Get cooperative_id from record (works for both table and page actions)
                            $record = $livewire->mountedTableActionRecord
                              ?? $livewire->record
                              ?? null;

                            // Fallback to tenant cooperative_id if record not available
                            $cooperativeId = $record?->cooperative_id ?? Filament::getTenant()?->id;

                            if (! $cooperativeId) {
                                return $query->whereRaw('1 = 0');
                            }

                            // Query couriers for this cooperative
                            // Only show active and available couriers
                            return $query->where('cooperative_id', $cooperativeId)
                                ->where('is_active', true)
                                ->where('is_available', true)
                                ->orderBy('name');
                        }
                    )
                    ->searchable()
                    ->preload()
                    ->required()
                    ->getOptionLabelFromRecordUsing(fn (Courier $record) => $record->name.' ('.$record->code.')')
                    ->helperText('Pilih driver yang akan menangani pengiriman pesanan ini'),
            ])
            ->fillForm(fn (Model $record): array => [
                'courier_id' => $record->courier_id,
            ])
            ->modalHeading('Assign Driver untuk Pengiriman')
            ->modalDescription('Pilih driver yang akan menangani pengiriman pesanan ini. Nomor resi akan otomatis dibuat.')
            ->visible(
                fn (Model $record): bool => $record->delivery_type === 'delivery' &&
                  in_array($record->status, ['processed', 'on_delivery'], true) &&
                  empty($record->courier_id)
            )
            ->requiresConfirmation()
            ->modalSubmitActionLabel('Assign')
            ->action(function (Order $record, array $data): void {
                $courier = Courier::find((int) $data['courier_id']);
                if (! $courier) {
                    Notification::make()
                        ->title('Gagal')
                        ->body('Driver tidak ditemukan')
                        ->danger()
                        ->send();

                    return;
                }

                $assigned = app(CourierAutoAssignService::class)->assignOrderToCourier(
                    $record,
                    $courier,
                    'Driver ditugaskan untuk pengiriman pesanan'
                );

                if (! $assigned) {
                    Notification::make()
                        ->title('Gagal')
                        ->body('Pesanan sudah memiliki driver atau tidak dapat di-assign.')
                        ->danger()
                        ->send();

                    return;
                }

                $message = "Driver {$courier->name} ({$courier->code}) telah ditugaskan untuk pesanan {$record->order_number}";
                $record->refresh();
                if ($record->tracking_number) {
                    $message .= " dengan nomor resi: {$record->tracking_number}";
                }

                Notification::make()
                    ->title('Driver Berhasil Diassign')
                    ->body($message)
                    ->success()
                    ->send();
            });
    }
}
