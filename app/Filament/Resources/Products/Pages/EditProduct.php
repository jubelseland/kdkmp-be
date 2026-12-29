<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ConsignedProductForm;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Product;
use App\Services\Consignment\ConsignmentProductService;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->record->is_consignment
            ? ['kind' => ProductResource::KIND_CONSIGNED, ConsignedProductForm::STATE_KEY => ConsignedProductForm::fill($this->record)]
            : [...$data, 'kind' => ProductResource::KIND_OWN];
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record->is_consignment) {
            return parent::handleRecordUpdate($record, Arr::except($data, ['kind', ConsignedProductForm::STATE_KEY]));
        }

        $goods = $data[ConsignedProductForm::STATE_KEY] ?? [];
        $service = app(ConsignmentProductService::class);

        return ConsignmentScreen::attempt('Barang belum disimpan', fn (): Product => DB::transaction(function () use ($service, $record, $goods): Product {
            // Isian yang tidak tampil tidak ikut terkirim; nilai lamanya dipertahankan.
            $service->updateDetails($record, [...$record->only(['description', 'food_permit_number']), ...$goods], ConsignmentScreen::user());

            return $service->changePrices($record, $goods, ConsignmentScreen::user());
        }));
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->hidden(fn (Product $record): bool => $record->is_consignment),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index', $this->record->is_consignment ? ['jenis' => ProductResource::KIND_CONSIGNED] : []);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Produk berhasil diperbarui';
    }

    protected function afterSave(): void
    {
        // Satuan barang titipan sudah ditulis layanan titipan.
        if ($this->record->is_consignment || $this->shouldUseMultiUnits()) {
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
