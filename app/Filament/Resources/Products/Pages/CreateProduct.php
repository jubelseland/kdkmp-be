<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    public function getTitle(): string
    {
        return 'Buat Produk Baru';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Produk berhasil dibuat';
    }

    protected function afterCreate(): void
    {
        if ($this->shouldUseMultiUnits()) {
            return;
        }

        $this->syncSingleDefaultUnit($this->record);
    }

    protected function shouldUseMultiUnits(): bool
    {
        $raw = $this->form->getRawState();

        return (bool) ($raw['use_multi_units'] ?? false);
    }

    protected function syncSingleDefaultUnit(Product $product): void
    {
        $product->units()->delete();
        $product->unsetRelation('units');
        $product->ensureDefaultUnit();
    }
}
