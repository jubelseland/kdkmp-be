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
use Illuminate\Support\Facades\Log;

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
            // Only show active couriers
            $currentCourierId = $record?->courier_id ?? null;

            $query = Courier::where('cooperative_id', $cooperativeId)
              ->where('is_active', true);

            // Cek tracking terakhir untuk menentukan logika exclude
            $latestStatus = null;
            if ($record?->id) {
              $latestStatus = DeliveryTracking::getLatestStatusForOrder($record->id);
            }

            // Jika tracking terakhir adalah on_hold, allow kurir yang membuat on_hold untuk di-assign lagi
            // (termasuk jika dia adalah current courier - untuk resume)
            if ($latestStatus === DeliveryTracking::STATUS_ON_HOLD) {
              // Tidak perlu exclude current courier jika tracking terakhir on_hold
              // Karena kita ingin allow kurir yang sama untuk resume
            } else {
              // Jika tracking terakhir bukan on_hold, exclude current courier (standar behavior)
              if ($currentCourierId) {
                $query->where('id', '!=', (int) $currentCourierId);
              }

              // Exclude kurir yang pernah membuat tracking on_hold
              if ($record?->id) {
                $onHoldCourierIds = DeliveryTracking::where('order_id', $record->id)
                  ->where('status', DeliveryTracking::STATUS_ON_HOLD)
                  ->distinct()
                  ->pluck('courier_id')
                  ->toArray();

                if (!empty($onHoldCourierIds)) {
                  $query->whereNotIn('id', $onHoldCourierIds);
                }
              }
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
                if (!$record) {
                  return;
                }

                $selectedCourierId = (int) $value;

                // Cek tracking terakhir
                $latestStatus = null;
                if ($record->id) {
                  $latestStatus = DeliveryTracking::getLatestStatusForOrder($record->id);
                }

                // Jika tracking terakhir adalah on_hold, allow kurir yang sama (untuk resume)
                // Tidak perlu validasi, karena tujuan reassign adalah untuk resume atau ganti kurir
                if ($latestStatus !== DeliveryTracking::STATUS_ON_HOLD) {
                  // Jika tracking terakhir bukan on_hold, check jika selected courier adalah current courier
                  if ($record->courier_id) {
                    $currentCourierId = (int) $record->courier_id;
                    if ($currentCourierId === $selectedCourierId) {
                      $fail('Driver baru tidak boleh sama dengan driver saat ini.');
                      return;
                    }
                  }

                  // Check if selected courier pernah membuat tracking on_hold
                  if ($record->id) {
                    $hasOnHoldTracking = DeliveryTracking::where('order_id', $record->id)
                      ->where('courier_id', $selectedCourierId)
                      ->where('status', DeliveryTracking::STATUS_ON_HOLD)
                      ->exists();

                    if ($hasOnHoldTracking) {
                      $fail('Driver ini tidak dapat di-assign kembali karena sebelumnya telah membuat status on_hold untuk pesanan ini.');
                    }
                  }
                }
                // Jika latestStatus === on_hold, tidak ada validasi - allow kurir yang sama untuk resume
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

        // Cek tracking terakhir untuk menentukan apakah allow reassign ke kurir yang sama
        $latestStatus = DeliveryTracking::getLatestStatusForOrder($record->id);

        // Jika tracking terakhir BUKAN on_hold, check validasi standar
        if ($latestStatus !== DeliveryTracking::STATUS_ON_HOLD) {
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

          // Check if new courier pernah membuat tracking on_hold
          $hasOnHoldTracking = DeliveryTracking::where('order_id', $record->id)
            ->where('courier_id', $newCourierId)
            ->where('status', DeliveryTracking::STATUS_ON_HOLD)
            ->exists();

          if ($hasOnHoldTracking) {
            $newCourierTemp = Courier::find($newCourierId);
            $newCourierName = $newCourierTemp ? $newCourierTemp->name . ' (' . $newCourierTemp->code . ')' : 'ID: ' . $newCourierId;

            Notification::make()
              ->title('Gagal')
              ->body("Driver {$newCourierName} tidak dapat di-assign kembali karena sebelumnya telah membuat status on_hold untuk pesanan ini.")
              ->danger()
              ->send();
            return;
          }
        }
        // Jika latestStatus === on_hold, tidak ada validasi - allow reassign ke kurir yang sama untuk resume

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

        // notification to new courier via firebase
        try {
          if ($newCourier->fcm_token) {
            $firebase = app(\App\Services\FirebaseService::class);
            $firebase->sendNotification(
              $newCourier->fcm_token,
              'Tugas Pengiriman Baru (Reassign)!',
              "Hai {$newCourier->name}, pesanan #{$record->order_number} dialihkan kepadamu. Segera proses ya!",
              [
                'order_id' => (string) $record->id,
                'type'     => 'NEW_ORDER'
              ]
            );
          }
        } catch (\Exception $e) {
          Log::error("Gagal mengirim notifikasi FCM ke kurir baru (reassign): " . $e->getMessage());
        }

        Notification::make()
          ->title('Driver Berhasil Direassign')
          ->body($message)
          ->success()
          ->send();
      });
  }
}
