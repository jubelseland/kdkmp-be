<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Courier;
use App\Models\DeliveryTracking;
use App\Models\Order;
use Filament\Actions\Action;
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
          ->options(function ($livewire) {
            // Get cooperative_id from record
            $record = $livewire->mountedTableActionRecord
              ?? $livewire->record
              ?? null;

            $cooperativeId = $record?->cooperative_id ?? \Filament\Facades\Filament::getTenant()?->id;

            if (!$cooperativeId) {
              return [];
            }

            // Query couriers for this cooperative
            // Exclude current courier and only show active couriers
            $currentCourierId = $record?->courier_id ?? null;

            $query = Courier::where('cooperative_id', $cooperativeId)
              ->where('is_active', true);

            // Always exclude current courier from selection to prevent selecting the same courier
            if ($currentCourierId) {
              $query->where('id', '!=', (int) $currentCourierId);
            }

            return $query->orderBy('name')
              ->get()
              ->mapWithKeys(function ($courier) {
                return [$courier->id => $courier->name . ' (' . $courier->code . ')'];
              });
          })
          ->searchable()
          ->required()
          ->helperText('Pilih driver baru yang akan menggantikan driver saat ini')
          ->default(null)
          ->rules([
            function ($livewire) {
              return function (string $attribute, $value, \Closure $fail) use ($livewire) {
                $record = $livewire->mountedTableActionRecord ?? $livewire->record ?? null;
                if ($record && $record->courier_id) {
                  $currentCourierId = (int) $record->courier_id;
                  $selectedCourierId = (int) $value;

                  if ($currentCourierId === $selectedCourierId) {
                    $fail('Driver baru tidak boleh sama dengan driver saat ini.');
                  }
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
        fn(Model $record): bool =>
        $record->delivery_type === 'delivery' &&
          in_array($record->status, ['processed', 'on_delivery', 'delivered'], true) &&
          !empty($record->courier_id)
      )
      ->requiresConfirmation()
      ->modalSubmitActionLabel('Reassign')
      ->action(function (Order $record, array $data): void {
        // Get current courier ID from the record (don't refresh to avoid race conditions)
        $oldCourierId = $record->courier_id ? (int) $record->courier_id : null;

        // Validate new courier ID is provided
        if (!isset($data['courier_id']) || empty($data['courier_id'])) {
          Notification::make()
            ->title('Gagal')
            ->body('Pilih driver baru terlebih dahulu')
            ->danger()
            ->send();
          return;
        }

        $newCourierId = (int) $data['courier_id'];
        $reason = $data['reassignment_reason'] ?? 'Reassign driver';

        // Validate old courier exists
        if (!$oldCourierId) {
          Notification::make()
            ->title('Gagal')
            ->body('Pesanan belum memiliki driver')
            ->danger()
            ->send();
          return;
        }

        // Check if new courier is same as old courier (must be different)
        if ($oldCourierId === $newCourierId) {
          $oldCourier = Courier::find($oldCourierId);
          $oldCourierName = $oldCourier ? $oldCourier->name . ' (' . $oldCourier->code . ')' : 'ID: ' . $oldCourierId;

          Notification::make()
            ->title('Gagal')
            ->body("Driver baru tidak boleh sama dengan driver saat ini ({$oldCourierName}). Silakan pilih driver yang berbeda dari pilihan yang tersedia.")
            ->danger()
            ->send();
          return;
        }

        // Get courier instances
        $oldCourier = Courier::find($oldCourierId);
        $newCourier = Courier::find($newCourierId);

        if (!$oldCourier) {
          Notification::make()
            ->title('Gagal')
            ->body('Driver saat ini tidak ditemukan')
            ->danger()
            ->send();
          return;
        }

        if (!$newCourier) {
          Notification::make()
            ->title('Gagal')
            ->body('Driver baru tidak ditemukan')
            ->danger()
            ->send();
          return;
        }

        // Update order with new courier
        $record->courier_id = $newCourierId;
        $record->courier_assigned_at = now();
        $record->courier_notes = $reason;
        $record->save();

        // Create new delivery tracking entry for reassignment
        DeliveryTracking::create([
          'order_id' => $record->id,
          'courier_id' => $newCourierId,
          'status' => DeliveryTracking::STATUS_ASSIGNED,
          'notes' => "Reassign dari driver {$oldCourier->name} ({$oldCourier->code}). Alasan: {$reason}",
        ]);

        // Build notification message
        $message = "Driver diganti dari {$oldCourier->name} ({$oldCourier->code}) menjadi {$newCourier->name} ({$newCourier->code}) untuk pesanan {$record->order_number}";
        if ($reason) {
          $message .= ". Alasan: {$reason}";
        }

        Notification::make()
          ->title('Driver Berhasil Direassign')
          ->body($message)
          ->success()
          ->send();
      });
  }
}
