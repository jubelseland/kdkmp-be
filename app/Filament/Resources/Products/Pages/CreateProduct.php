<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ConsignedProductForm;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Product;
use App\Services\Consignment\ConsignmentProductService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    public function getTitle(): string
    {
        return 'Buat Produk Baru';
    }

    /** Jenis yang terpilih saat formulir dibuka; diingat supaya "Buat & buat lainnya" tidak kembali ke barang toko. */
    #[Locked]
    #[Url(as: 'jenis')]
    public ?string $kind = null;

    /** Jenis barang yang dipilih; dibatasi pada yang boleh ditambahkan pengguna ini. */
    private function isConsigned(): bool
    {
        return ProductResource::allowedKind($this->form->getRawState()['kind'] ?? null) === ProductResource::KIND_CONSIGNED;
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $this->kind = $this->isConsigned() ? ProductResource::KIND_CONSIGNED : ProductResource::KIND_OWN;

        if ($this->isConsigned()) {
            $goods = $data[ConsignedProductForm::STATE_KEY] ?? [];

            return ConsignmentScreen::attempt('Barang belum disimpan', fn (): Product => app(ConsignmentProductService::class)->register(
                ConsignmentScreen::supplier($goods['supplier_id'] ?? null),
                $goods,
                $goods,
                ConsignmentScreen::user(),
            ));
        }

        return parent::handleRecordCreation(Arr::except($data, ['kind', ConsignedProductForm::STATE_KEY]));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index', $this->isConsigned() ? ['jenis' => ProductResource::KIND_CONSIGNED] : []);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Produk berhasil dibuat';
    }

    protected function afterCreate(): void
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
