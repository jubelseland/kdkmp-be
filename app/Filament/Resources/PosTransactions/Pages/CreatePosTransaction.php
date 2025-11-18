<?php

namespace App\Filament\Resources\PosTransactions\Pages;

use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreatePosTransaction extends CreateRecord
{
    protected static string $resource = PosTransactionResource::class;

    public function getTitle(): string
    {
        return 'Buat Transaksi POS';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Transaksi POS berhasil dibuat';
    }

    protected function afterCreate(): void
    {
        $transaction = $this->getRecord();
        $users = User::where('cooperative_id', $transaction->cooperative_id)->get();

        foreach ($users as $user) {
            Notification::make()
                ->title('Transaksi POS Baru!')
                ->icon('heroicon-o-rectangle-stack')
                ->body('Transaksi baru di toko: ' . ($transaction->store->name ?? '-') . ' dengan nomor: ' . $transaction->transaction_number)
                ->actions([
                    Action::make('view')
                        ->label('Lihat Transaksi')
                        ->url(PosTransactionResource::getUrl('view', ['record' => $transaction->id]))
                        ->markAsRead()
                        ->button(),
                ])
                ->sendToDatabase($user, isEventDispatched: true);
        }
    }
}
