<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Buat Pesanan Baru';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pesanan berhasil dibuat';
    }

    protected function afterCreate(): void
    {
        $order = $this->getRecord();
        $users = User::where('cooperative_id', $order->cooperative_id)->get();

        foreach ($users as $user) {
            Notification::make()
                ->title('Pesanan Baru!')
                ->icon('heroicon-o-shopping-cart')
                ->body('Pesanan baru dari ' . $order->member->full_name . ' dengan nomor: ' . $order->order_number)
                ->actions([
                    Action::make('view')
                        ->label('Lihat Pesanan')
                        ->url(OrderResource::getUrl('view', ['record' => $order->id]))
                        ->MarkAsRead()
                        ->button(),
                ])
                ->sendToDatabase($user, isEventDispatched: true);
        }
    }
}
