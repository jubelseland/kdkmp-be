<?php

namespace App\Filament\Resources\Products\Concerns;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Facades\Filament;
use Livewire\Attributes\Url;

/**
 * Halaman dokumen yang bisa dibuka dari kolom Referensi kartu stok, sehingga tombol kembalinya menuju kartu stok asal.
 */
trait ReturnsToStockCard
{
    /** ID produk pemilik kartu stok asal; kosong bila halaman dibuka dari tempat lain. */
    #[Url(as: 'kartu_stok')]
    public ?string $stockCardProduct = null;

    protected function stockCardUrl(): ?string
    {
        if (! ctype_digit((string) $this->stockCardProduct)) {
            return null;
        }

        $product = Product::query()
            ->where('cooperative_id', Filament::getTenant()?->getKey())
            ->find((int) $this->stockCardProduct);

        return $product && auth()->user()?->can('viewStockCard', $product)
            ? ProductResource::getUrl('stock-card', ['record' => $product])
            : null;
    }
}
