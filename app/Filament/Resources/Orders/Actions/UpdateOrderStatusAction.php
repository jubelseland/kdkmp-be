<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use Filament\Forms\Components\ToggleButtons;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Filament\Notifications\Notification;

class UpdateOrderStatusAction
{
  public static function make(): Action
  {
    return Action::make('updateStatus')
      ->label('Ubah Status')
      ->icon('heroicon-o-arrows-right-left')
      ->color('info')
      ->form([
        ToggleButtons::make('status')
          ->label('Status Pesanan')
          ->options([
            'pending' => 'Pending',
            'processed' => 'Diproses',
            'on_delivery' => 'Dikirim',
            'delivered' => 'Terkirim',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
          ])
          ->icons([
            'pending' => 'heroicon-o-clock',
            'processed' => 'heroicon-o-cog-6-tooth',
            'on_delivery' => 'heroicon-o-truck',
            'delivered' => 'heroicon-o-home-modern',
            'completed' => 'heroicon-o-check-badge',
            'cancelled' => 'heroicon-o-x-circle',
          ])
          ->inline()
          ->required()
          ->live(),
      ])
      ->fillForm(fn(Model $record): array => [
        'status' => $record->status,
      ])
      ->modalHeading('Perbarui Status Pesanan')
      ->visible(fn(Model $record): bool => in_array($record->status, [
        'pending',
        'processed',
        'on_delivery',
        'delivered',
        'cancelled',
      ], true))
      ->requiresConfirmation()
      ->modalSubmitActionLabel('Simpan')
      ->action(function (Order $record, array $data): void {
        $record->status = $data['status'];

        // Set milestone dates when moving into certain states
        if ($record->status === 'on_delivery' && empty($record->delivery_date)) {
          $record->delivery_date = now()->toDateString();
        }

        // Mark completed when delivered, if your flow requires setting completed_date at delivery completion
        if ($record->status === 'delivered' && empty($record->completed_date)) {
          $record->completed_date = now()->toDateString();
        }

        $record->save();

        // Notify the user
        $labels = [
          'pending' => 'Pending',
          'processed' => 'Diproses',
          'on_delivery' => 'Dikirim',
          'delivered' => 'Terkirim',
          'cancelled' => 'Dibatalkan',
        ];
        $label = $labels[$record->status] ?? strtoupper(str_replace('_', ' ', $record->status));
        $message = "Status pesanan {$record->order_number} diperbarui menjadi: {$label}";
        $notification = Notification::make()
          ->title('Status Pesanan Diperbarui')
          ->body($message);

        if ($record->status === 'cancelled') {
          $notification->danger();
        } elseif (in_array($record->status, ['delivered'], true)) {
          $notification->success();
        } else {
          $notification->info();
        }

        $notification->send();
      });
  }
}
