<?php

namespace App\Livewire\Concerns;

use App\Filament\Resources\Consignments\Actions\ReturnGoodsAction;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Consignment\ConsignmentReportService;
use App\Services\Consignment\ConsignmentSaleService;
use App\Support\ConsignmentPricing;
use App\Support\ConsignmentQuantity;
use App\Support\ConsignmentSalePlan;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use RuntimeException;

/**
 * Bagian kasir untuk barang titipan anggota: barang timbangan, sisa yang masih boleh dijual, dan diskon yang tidak
 * boleh mengurangi hak penitip.
 */
trait SellsConsignedGoods
{
    /** Titipan Anggota menyala di koperasi ini; dibaca sekali saat halaman dibuka. */
    #[Locked]
    public bool $consignmentEnabled = false;

    /** Kasir langsung mencatat barang yang ditarik dari rak, tanpa menunggu akhir periode. */
    public function returnConsignmentAction(): Action
    {
        return ReturnGoodsAction::make(fn (): bool => $this->consignmentEnabled)->color('gray')->link();
    }

    protected function consignmentNotice(): ?string
    {
        return $this->consignmentEnabled && $this->activeShift
            ? app(ConsignmentReportService::class)->nearExpiryNotice((int) Auth::user()->cooperative_id)
            : null;
    }

    /** Kasir mengetik berat dalam kg. Satu penimbangan menjadi satu baris keranjang dengan harga berat × harga per kg. */
    public function weighProductAction(): Action
    {
        return Action::make('weighProduct')
            ->label('Timbang')
            ->modalHeading(fn (array $arguments): string => 'Timbang '.($this->weighedProduct($arguments)?->name ?? 'barang'))
            ->modalDescription(function (array $arguments): ?string {
                $product = $this->weighedProduct($arguments);

                return $product
                    ? 'Harga Rp'.$this->formatNumber($this->posDisplayUnitPrice($product)).' per kg. Sisa '.ConsignmentQuantity::format($product, $this->sellableStock($product)).'.'
                    : null;
            })
            ->modalIcon(Heroicon::OutlinedScale)
            ->modalWidth('sm')
            ->modalSubmitActionLabel('Masukkan ke keranjang')
            ->modalCancelActionLabel('Batal')
            ->schema([
                TextInput::make('weight')
                    ->label('Berat')
                    ->suffix('kg')
                    ->placeholder('Contoh: 1,25')
                    ->extraInputAttributes(['inputmode' => 'decimal', 'autocomplete' => 'off'])
                    ->autofocus()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments, Action $action): void {
                $product = $this->weighedProduct($arguments);
                $grams = $product ? ConsignmentQuantity::fromInput($product, $data['weight']) : null;

                $problem = match (true) {
                    $product === null => 'Barang ini sudah tidak dijual.',
                    $grams === null || $grams < 1 => 'Tulis beratnya dengan angka, misalnya 1,25. Paling teliti 1 gram.',
                    $grams > $this->sellableStock($product) - $this->quantityInCart($product) => 'Beratnya melebihi sisa '.ConsignmentQuantity::format($product, max(0, $this->sellableStock($product) - $this->quantityInCart($product))).'.',
                    default => null,
                };

                if ($problem !== null) {
                    Notification::make()->title('Berat belum bisa dipakai')->body($problem)->danger()->send();
                    $action->halt();
                }

                $this->addWeighedLine($product, $grams);
            });
    }

    private function addWeighedLine(Product $product, int $grams): void
    {
        $unit = $this->resolveProductUnit($product);
        $item = [
            'line_key' => (string) Str::uuid(),
            'product_id' => $product->id,
            'product_unit_id' => $unit?->id,
            'is_weighed' => true,
            'unit_label' => ConsignmentQuantity::format($product, $grams),
            'conversion_factor' => $grams,
            'sku' => $product->sku,
            'name' => $product->name,
            'cost_price' => 0,
            'total_profit' => 0,
            'image_url' => is_array($product->images) ? ($product->images[0] ?? null) : null,
            'quantity' => 1,
            'discount_per_item' => 0,
        ];
        $item['price'] = $this->linePrice($product, $unit, $item, 1, $this->member_id ? (int) $this->member_id : null);

        $this->order_items[] = $item;
        $this->calculateTotal();
    }

    /** @param  array<string, mixed>  $arguments */
    private function weighedProduct(array $arguments): ?Product
    {
        return $this->scopeToOfficialStore(Product::query())
            ->where('is_active', true)
            ->where('is_weighed', true)
            ->with(['units' => fn ($query) => $query->where('is_active', true)->with('tiers')])
            ->find((int) ($arguments['product'] ?? 0));
    }

    /** Jumlah produk ini di keranjang, dalam satuan dasar. */
    private function quantityInCart(Product $product): int
    {
        return (int) collect($this->order_items)
            ->where('product_id', $product->id)
            ->sum(fn (array $item): int => (int) ($item['quantity'] ?? 0) * max(1, (int) ($item['conversion_factor'] ?? 1)));
    }

    /** Harga satu baris: harga satuannya, atau berat × harga per kg untuk barang timbangan. */
    protected function linePrice(Product $product, ?ProductUnit $unit, array $item, int $quantity, ?int $memberId): float
    {
        $price = $unit
            ? $unit->effectivePrice($quantity, $memberId)
            : $product->effectiveSellingPriceForMember($memberId);

        return $product->is_weighed
            ? ConsignmentPricing::weighedPrice($price, (int) ($item['conversion_factor'] ?? ConsignmentQuantity::GRAMS_PER_KG))
            : $price;
    }

    /** Stok yang boleh dijual. Titipan yang sudah lewat tanggal kedaluwarsa tidak ikut dihitung. */
    protected function sellableStock(Product $product): int
    {
        return $product->is_consignment
            ? app(ConsignmentSaleService::class)->sellableQuantity($product)
            : (int) $product->stock_quantity;
    }

    /** Titipan yang habis atau semua sisanya sudah kedaluwarsa tidak bisa masuk keranjang. */
    protected function rejectsUnsellable(Product $product, ?int $productUnitId): bool
    {
        $factor = max(1, (int) $this->resolveProductUnit($product, $productUnitId)?->conversion_factor);

        try {
            app(ConsignmentSaleService::class)->assertSellable($product, $this->quantityInCart($product) + $factor);
        } catch (RuntimeException $e) {
            Notification::make()->title('Tidak bisa dijual')->body($e->getMessage())->danger()->send();

            return true;
        }

        return false;
    }

    /** Hak penitip untuk isi keranjang sekarang, dengan diskon yang sedang terpasang. */
    protected function consignmentPlan(): ConsignmentSalePlan
    {
        $items = array_values($this->order_items);
        $products = Product::query()
            ->consigned()
            ->whereKey(array_column($items, 'product_id'))
            ->get()
            ->keyBy('id');

        if ($products->isEmpty()) {
            return new ConsignmentSalePlan;
        }

        return app(ConsignmentSaleService::class)->plan(
            array_map(fn (array $item): array => [
                'product' => $products->get((int) $item['product_id']),
                'product_unit_id' => isset($item['product_unit_id']) ? (int) $item['product_unit_id'] : null,
                'factor' => max(1, (int) ($item['conversion_factor'] ?? 1)),
                'quantity' => (int) $item['quantity'],
                'subtotal' => round($this->lineSubtotal($item), 2),
            ], $items),
            round($this->applied_discount_amount, 2),
        );
    }

    /** Diskon yang mengurangi hak penitip ditolak sebelum layar pembayaran dibuka. */
    protected function rejectsUnfairDiscount(): bool
    {
        $rejection = $this->consignmentPlan()->rejection;

        if ($rejection === null) {
            return false;
        }

        Notification::make()->title('Diskon ditolak')->body($rejection)->danger()->send();

        return true;
    }
}
