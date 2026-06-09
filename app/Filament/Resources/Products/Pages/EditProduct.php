<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Produk berhasil diperbarui';
    }

    protected function afterSave(): void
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

        $product->units()->create([
            'cooperative_id' => $product->cooperative_id,
            'label' => ucfirst((string) $product->unit),
            'unit' => (string) $product->unit,
            'conversion_factor' => 1,
            'selling_price' => (float) ($product->selling_price ?? 0),
            'member_selling_price' => $product->member_selling_price !== null ? (float) $product->member_selling_price : null,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 0,
        ]);
    }
}
