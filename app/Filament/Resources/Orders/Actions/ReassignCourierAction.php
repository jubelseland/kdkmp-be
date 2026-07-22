<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Actions;

use App\Exceptions\OrderOperationException;
use App\Models\Order;
use App\Services\CourierAutoAssignService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class ReassignCourierAction
{
    public static function make(): Action
    {
        return Action::make('reassignCourier')
            ->label('Reassign Driver')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->form([
                Select::make('courier_id')
                    ->label('Pilih Driver Baru')
                    ->options(function ($livewire): array {
                        $record = self::resolveRecord($livewire);

                        if (! $record instanceof Order) {
                            return [];
                        }

                        if (! $record->cooperative_id) {
                            $tenantId = Filament::getTenant()?->id;
                            if ($tenantId) {
                                $record->cooperative_id = $tenantId;
                            }
                        }

                        return app(CourierAutoAssignService::class)
                            ->eligibleCouriersForReassign($record);
                    })
                    ->searchable()
                    ->required()
                    ->helperText('Pilih driver baru yang akan menggantikan driver saat ini')
                    ->default(null)
                    ->rules([
                        function ($livewire) {
                            return function (string $attribute, $value, \Closure $fail) use ($livewire): void {
                                $record = self::resolveRecord($livewire);

                                if (! $record instanceof Order) {
                                    return;
                                }

                                try {
                                    app(CourierAutoAssignService::class)
                                        ->assertCourierEligibleForReassign($record, (int) $value);
                                } catch (OrderOperationException $e) {
                                    $fail($e->getMessage());
                                }
                            };
                        },
                    ]),

                Textarea::make('reassignment_reason')
                    ->label('Alasan Reassign')
                    ->placeholder('Contoh: Driver sebelumnya tidak dapat menyelesaikan tugas')
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->modalHeading('Reassign Driver untuk Pengiriman')
            ->modalDescription('Ganti driver yang menangani pengiriman pesanan ini. Tracking history akan tetap tersimpan.')
            ->visible(
                fn (Model $record): bool => $record->delivery_type === 'delivery' &&
                    in_array($record->status, ['processed', 'on_delivery', 'delivered'], true) &&
                    ! empty($record->courier_id)
            )
            ->requiresConfirmation()
            ->modalSubmitActionLabel('Reassign')
            ->action(function (Order $record, array $data): void {
                if (empty($data['courier_id'])) {
                    Notification::make()
                        ->title('Gagal')
                        ->body('Pilih driver baru terlebih dahulu')
                        ->danger()
                        ->send();

                    return;
                }

                try {
                    $result = app(CourierAutoAssignService::class)->reassignOrderToCourier(
                        $record,
                        (int) $data['courier_id'],
                        $data['reassignment_reason'] ?? null,
                    );

                    Notification::make()
                        ->title('Driver Berhasil Direassign')
                        ->body($result['message'])
                        ->success()
                        ->send();
                } catch (OrderOperationException $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    private static function resolveRecord(mixed $livewire): ?Order
    {
        $record = $livewire->mountedTableActionRecord
            ?? $livewire->record
            ?? null;

        return $record instanceof Order ? $record : null;
    }
}
