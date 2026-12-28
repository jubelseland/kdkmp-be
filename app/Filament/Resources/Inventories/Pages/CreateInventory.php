<?php

namespace App\Filament\Resources\Inventories\Pages;

use App\Exceptions\StockDocumentException;
use App\Filament\Resources\Inventories\InventoryResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateInventory extends CreateRecord
{
    protected static string $resource = InventoryResource::class;

    public function create(bool $another = false): void
    {
        try {
            parent::create($another);
        } catch (StockDocumentException $exception) {
            // Transaksi sudah dibatalkan; lepaskan record-nya supaya isian bisa diperbaiki dan disimpan ulang.
            $this->record = null;
            $this->form->model($this->getModel());

            Notification::make()
                ->title('Dokumen stok belum disimpan')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
