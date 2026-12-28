<?php

namespace App\Services;

use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use App\Models\Store;
use App\Support\MediaUrl;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Salinan katalog kasir untuk mode offline: produk toko resmi beserta satuan dan harga bertingkat,
 * kategori, metode bayar manual, dan anggota aktif. Harga modal sengaja tidak ikut, karena dihitung server saat sinkron.
 */
class PosOfflineCatalogBuilder
{
    public const SCHEMA = 2;

    /**
     * @return array{schema: int, version: string, generated_at: string, cooperative_id: int, store: array<string, mixed>|null, categories: array<int, array<string, mixed>>, payment_methods: array<int, array<string, mixed>>, members: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>}
     */
    public function build(int $cooperativeId): array
    {
        $store = Store::official()->where('cooperative_id', $cooperativeId)->first();

        $products = Product::query()
            ->where('cooperative_id', $cooperativeId)
            ->when($store, fn ($query) => $query->where('store_id', $store->id))
            ->where('is_active', true)
            ->with([
                'units' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->with('tiers'),
                'categories:product_categories.id',
                'consignmentTerm',
            ])
            ->orderBy('name')
            ->get();
        $expiries = $this->expiries($products);
        $products = $products
            ->map(fn (Product $product): array => $this->product($product, $expiries[$product->id] ?? []))
            ->all();

        $payload = [
            'schema' => self::SCHEMA,
            'cooperative_id' => $cooperativeId,
            'store' => $store ? [
                'id' => $store->id,
                'name' => $store->name,
                'address' => $store->address,
                'phone' => $store->phone,
            ] : null,
            'categories' => ProductCategory::query()
                ->where('cooperative_id', $cooperativeId)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (ProductCategory $category): array => ['id' => $category->id, 'name' => $category->name])
                ->all(),
            'payment_methods' => PaymentMethod::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->forCashier()
                ->get()
                // Belanja kredit butuh cek limit di server saat bayar, jadi tidak tersedia offline.
                ->filter(fn (PaymentMethod $method): bool => $method->isManual() && ! $method->isMemberCredit())
                ->sortByDesc(fn (PaymentMethod $method): bool => $this->isCash($method))
                ->map(fn (PaymentMethod $method): array => [
                    'id' => $method->id,
                    'name' => $method->name,
                    'type' => $method->type,
                    'is_cash' => $this->isCash($method),
                    'qr_url' => $method->type === 'qris' ? MediaUrl::fromKey($method->account_details['qr_image'] ?? null) : null,
                    'merchant_name' => $method->type === 'qris' ? ($method->account_details['merchant_name'] ?? null) : null,
                ])
                ->values()
                ->all(),
            // Hanya nama dan nomor anggota aktif (tanpa kontak) agar data pribadi di perangkat seminimal mungkin.
            'members' => Member::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('membership_status', 'active')
                ->orderBy('full_name')
                ->get(['id', 'full_name', 'member_number'])
                ->map(fn (Member $member): array => [
                    'id' => $member->id,
                    'name' => (string) $member->full_name,
                    'number' => (string) $member->member_number,
                ])
                ->all(),
            'max_change_amount' => (int) config('pos.max_change_amount'),
            'products' => $products,
        ];

        return [
            'schema' => self::SCHEMA,
            'version' => sha1((string) json_encode($payload)),
            'generated_at' => now()->toIso8601String(),
            ...$payload,
        ];
    }

    private function isCash(PaymentMethod $method): bool
    {
        return $method->type === 'cash' || strtoupper((string) ($method->code ?? '')) === 'CASH';
    }

    /**
     * @param  list<array{expires_on: string, quantity: int}>  $expiries
     * @return array<string, mixed>
     */
    private function product(Product $product, array $expiries): array
    {
        $images = is_array($product->images) ? $product->images : [];

        $units = $product->units->isEmpty()
            ? [$this->fallbackUnit($product)]
            : $product->units->map(fn (ProductUnit $unit): array => $this->unit($unit))->all();

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'unit' => $product->unit,
            'stock_quantity' => (int) $product->stock_quantity,
            'image' => MediaUrl::fromKey($images[0] ?? null),
            'category_ids' => $product->categories->pluck('id')->all(),
            'units' => $units,
            'is_weighed' => (bool) $product->is_weighed,
            // Dasar hak penitip, supaya kasir offline menolak diskon yang mengurangi hak itu; null untuk barang koperasi.
            'consignment' => $product->consignmentTerm ? [
                'scheme' => $product->consignmentTerm->scheme->value,
                'value' => (float) $product->consignmentTerm->value,
            ] : null,
            'expiries' => $expiries,
        ];
    }

    /**
     * Sisa titipan menurut tanggal kedaluwarsa, supaya barang yang lewat tanggal saat perangkat offline tidak terjual.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, list<array{expires_on: string, quantity: int}>>
     */
    private function expiries(Collection $products): array
    {
        return ProductStockLayer::query()
            ->whereIn('product_stock_layers.product_id', $products->where('is_consignment', true)->pluck('id'))
            ->where('quantity_remaining', '>', 0)
            ->join('consignment_receipt_items as item', 'item.id', '=', 'product_stock_layers.consignment_receipt_item_id')
            ->whereNotNull('item.expires_on')
            ->groupBy('product_stock_layers.product_id', 'item.expires_on')
            ->orderBy('item.expires_on')
            ->toBase()
            ->get(['product_stock_layers.product_id', 'item.expires_on', DB::raw('SUM(quantity_remaining) as quantity')])
            ->groupBy('product_id')
            ->map(fn ($rows): array => $rows->map(fn ($row): array => [
                'expires_on' => substr((string) $row->expires_on, 0, 10),
                'quantity' => (int) $row->quantity,
            ])->all())
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function unit(ProductUnit $unit): array
    {
        return [
            'id' => $unit->id,
            'label' => $unit->label,
            'conversion_factor' => max(1, (int) $unit->conversion_factor),
            'selling_price' => (float) $unit->selling_price,
            'member_selling_price' => $unit->member_selling_price !== null ? (float) $unit->member_selling_price : null,
            'is_default' => (bool) $unit->is_default,
            'tiers' => $unit->tiers->map(fn (ProductUnitTier $tier): array => [
                'min_quantity' => (int) $tier->min_quantity,
                'price' => (float) $tier->price,
                'member_price' => $tier->member_price !== null ? (float) $tier->member_price : null,
            ])->values()->all(),
        ];
    }

    /**
     * Produk lama tanpa satuan: server membuat satuan bawaan dari harga produk saat transaksi disimpan.
     *
     * @return array<string, mixed>
     */
    private function fallbackUnit(Product $product): array
    {
        return [
            'id' => null,
            'label' => $product->unit ?: 'pcs',
            'conversion_factor' => 1,
            'selling_price' => (float) $product->selling_price,
            'member_selling_price' => $product->member_selling_price !== null ? (float) $product->member_selling_price : null,
            'is_default' => true,
            'tiers' => [],
        ];
    }
}
