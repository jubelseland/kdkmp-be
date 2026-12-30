<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Data produk sesuai tab, filter, dan pencarian yang sedang tampil. Lembar dan judul kolomnya sama dengan templat
 * impor, jadi hasilnya bisa diimpor kembali. Data yang tidak ada dikosongkan, judul kolomnya tetap ditulis.
 */
class ProductExport implements Export, WithMultipleSheets
{
    public const HEADINGS = [
        'SKU', 'Barcode', 'Nama', 'Kategori', 'Satuan Dasar', 'Harga Beli', 'Harga Jual', 'Harga Anggota', 'Stok', 'Stok Satuan Lain',
        'Berat (kg)', 'Tanggal Kedaluwarsa', 'Deskripsi', 'Perlu Resep', 'Produk Unggulan', 'Status', 'Kode Produk Nasional', 'Tipe', 'Toko',
    ];

    public const UNIT_HEADINGS = ['Barcode Produk', 'Nama Produk', 'Nama Satuan', 'Kode Satuan', 'Isi', 'Harga Jual', 'Harga Anggota', 'Stok', 'Sisa Satuan Dasar'];

    public const TIER_HEADINGS = ['Barcode Produk', 'Nama Produk', 'Satuan', 'Beli Minimal', 'Harga', 'Harga Anggota'];

    private const TYPES = ['grocery' => 'Sembako', 'pharmacy' => 'Apotek', 'general' => 'General Store'];

    /** @param  Builder<Product>  $query */
    public function __construct(private readonly Builder $query) {}

    public function sheets(): array
    {
        $products = $this->query->with(['categories', 'store', 'units.tiers'])->get();

        return [
            new ProductImportTemplateSheet(ProductImportTemplateExport::SHEET_PRODUCTS, self::HEADINGS, $products->map($this->productRow(...))->all()),
            new ProductImportTemplateSheet(ProductImportTemplateExport::SHEET_UNITS, self::UNIT_HEADINGS, $products->flatMap($this->unitRows(...))->all()),
            new ProductImportTemplateSheet(ProductImportTemplateExport::SHEET_TIERS, self::TIER_HEADINGS, $products->flatMap($this->tierRows(...))->all()),
        ];
    }

    /** @return list<mixed> */
    private function productRow(Product $product): array
    {
        return [
            $product->sku,
            $product->barcode,
            $product->name,
            $product->categories->pluck('name')->implode(', '),
            $product->unit,
            $this->number($product->purchase_price),
            $this->number($product->selling_price),
            $this->number($product->member_selling_price),
            (int) $product->stock_quantity,
            $product->largerUnits()->map(fn (ProductUnit $unit): string => $unit->stockText((int) $product->stock_quantity, $product->unit ?: 'pcs'))->implode(' / '),
            $this->number($product->weight),
            $product->expiry_date?->format('Y-m-d'),
            $this->plainText($product->description),
            $product->requires_prescription ? 'Ya' : 'Tidak',
            $product->is_featured ? 'Ya' : 'Tidak',
            $product->is_active ? 'Aktif' : 'Nonaktif',
            $product->simkopdes_product_code,
            self::TYPES[$product->type] ?? $product->type,
            $product->store?->name,
        ];
    }

    /** @return Collection<int, list<mixed>> */
    private function unitRows(Product $product): Collection
    {
        return $product->largerUnits()->toBase()->map(fn (ProductUnit $unit): array => [
            $product->barcode,
            $product->name,
            $unit->label,
            $unit->unit,
            $unit->conversion_factor,
            $this->number($unit->selling_price),
            $this->number($unit->member_selling_price),
            ...$unit->splitStock((int) $product->stock_quantity),
        ]);
    }

    /** @return Collection<int, list<mixed>> */
    private function tierRows(Product $product): Collection
    {
        return $product->units->toBase()->where('is_active', true)->flatMap(
            fn (ProductUnit $unit): Collection => $unit->tiers->toBase()->map(fn (ProductUnitTier $tier): array => [
                $product->barcode,
                $product->name,
                $unit->conversion_factor > 1 ? $unit->label : $product->unit,
                $tier->min_quantity,
                $this->number($tier->price),
                $this->number($tier->member_price),
            ]),
        );
    }

    private function number(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /** Deskripsi disimpan sebagai HTML; di Excel cukup teksnya. */
    private function plainText(?string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>\R?/i', '/<\/(p|li|h\d|div)>/i'], "\n", (string) $html);

        return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
