<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use Filament\Actions\Action;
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
      ->visible(fn(Model $record) => $record->delivery_type === 'pickup' && $record->status === 'processed')
      ->modalWidth('sm')
      ->form([
        \Filament\Forms\Components\ToggleButtons::make('status')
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
          ->default(fn(Model $record) => $record->status === 'completed' ? 'completed' : ($record->status === 'cancelled' ? 'cancelled' : null)),

        \Filament\Forms\Components\Textarea::make('notes')
          ->label('Catatan')
          ->placeholder('Catatan tambahan (opsional)')
          ->rows(3)
          ->visible(fn(callable $get) => $get('status') === 'cancelled'),
      ])
      ->modalHeading('Update Status Pesanan')
      ->modalSubmitActionLabel('Update Status')
      ->action(function (Order $record, array $data): void {
        $oldStatus = $record->status;
        $newStatus = $data['status'];

        // Update status
        $updateData = [
          'status' => $newStatus,
          'processed_by' => Auth::id(),
        ];

        // Set tanggal sesuai status
        if ($newStatus === 'completed' && $oldStatus !== 'completed') {
          $updateData['completed_date'] = now()->toDateString();
        }

        if ($newStatus === 'cancelled' && !empty($data['notes'])) {
          $updateData['cancellation_reason'] = $data['notes'];
        }

        $record->update($updateData);

        $statusLabels = [
          'processed' => 'Diproses',
          'completed' => 'Selesai',
          'cancelled' => 'Dibatalkan',
        ];

        Notification::make()
          ->title('Status Berhasil Diupdate')
          ->body("Status pesanan {$record->order_number} diubah dari " . ($statusLabels[$oldStatus] ?? $oldStatus) . " menjadi " . ($statusLabels[$newStatus] ?? $newStatus) . ".")
          ->success()
          ->send();
      });
  }
}
