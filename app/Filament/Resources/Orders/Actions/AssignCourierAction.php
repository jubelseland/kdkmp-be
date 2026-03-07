<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Helpers\NumberGenerator;
use App\Models\Courier;
use App\Models\DeliveryTracking;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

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
              $cooperativeId = $record?->cooperative_id ?? \Filament\Facades\Filament::getTenant()?->id;

              if (!$cooperativeId) {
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
          ->getOptionLabelFromRecordUsing(fn(Courier $record) => $record->name . ' (' . $record->code . ')')
          ->helperText('Pilih driver yang akan menangani pengiriman pesanan ini'),
      ])
      ->fillForm(fn(Model $record): array => [
        'courier_id' => $record->courier_id,
      ])
      ->modalHeading('Assign Driver untuk Pengiriman')
      ->modalDescription('Pilih driver yang akan menangani pengiriman pesanan ini. Nomor resi akan otomatis dibuat.')
      ->visible(
        fn(Model $record): bool =>
        $record->delivery_type === 'delivery' &&
          in_array($record->status, ['processed', 'on_delivery'], true) &&
          empty($record->courier_id)
      )
      ->requiresConfirmation()
      ->modalSubmitActionLabel('Assign')
      ->action(function (Order $record, array $data): void {
        // Generate tracking number if not exists
        if (empty($record->tracking_number)) {
          $record->tracking_number = NumberGenerator::generateTrackingNumber($record->cooperative_id);
        }

        // Assign courier
        $record->courier_id = $data['courier_id'];
        $record->courier_assigned_at = now();

        // Update status to on_delivery if still processed
        if ($record->status === 'processed') {
          $record->status = 'on_delivery';
          if (empty($record->delivery_date)) {
            $record->delivery_date = now()->toDateString();
          }
        }

        $record->save();

        // Create initial delivery tracking entry
        DeliveryTracking::create([
          'order_id' => $record->id,
          'courier_id' => $record->courier_id,
          'status' => DeliveryTracking::STATUS_ASSIGNED,
          'notes' => 'Driver ditugaskan untuk pengiriman pesanan',
        ]);

        // Notify the user via Filament
        $courier = Courier::find($record->courier_id);
        $message = "Driver {$courier->name} ({$courier->code}) telah ditugaskan untuk pesanan {$record->order_number}";
        if ($record->tracking_number) {
          $message .= " dengan nomor resi: {$record->tracking_number}";
        }

        // notification to courier via firebase
        try {
          if ($courier->fcm_token) {
            $firebase = app(\App\Services\FirebaseService::class);
            $firebase->sendNotification(
              $courier->fcm_token,
              'Pesanan Baru Masuk!',
              "Hai {$courier->name}, kamu baru saja menerima tugas pengiriman baru untuk pesanan #{$record->order_number}. Segera cek aplikasi!",
              [
                'order_id' => (string) $record->id,
                'type'     => 'NEW_ORDER'
              ]
            );
          }
        } catch (\Exception $e) {
          Log::error("Gagal mengirim notifikasi FCM ke kurir: " . $e->getMessage());
        }

        Notification::make()
          ->title('Driver Berhasil Diassign')
          ->body($message)
          ->success()
          ->send();
      });
  }
}
