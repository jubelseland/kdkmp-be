<?php

declare(strict_types=1);

namespace App\Services;

use App\Imports\ProductImportSheet;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductStockLayer;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;

/**
 * Impor produk dan stok awal dari Excel untuk toko resmi. Dua tahap: analyze() hanya membaca dan memeriksa
 * (tidak menyimpan apa pun), commit() menyimpan baris yang lolos. Produk yang sudah ada dilewati, tidak ditimpa.
 */
class ProductImportService
{
    public const MAX_ROWS = 2000;

    public const STATUS_NEW = 'new';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_ERROR = 'error';

    /**
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function analyze(Store $store, string $path): array
    {
        $this->assertOfficial($store);

        $sheets = Excel::toArray(new ProductImportSheet, $path);
        $raw = $sheets[0] ?? [];

        $raw = array_values(array_filter($raw, fn (array $row): bool => $this->hasAnyValue($row)));

        if (count($raw) > self::MAX_ROWS) {
            throw new RuntimeException('Berkas berisi '.count($raw).' baris; maksimal '.self::MAX_ROWS.' baris per impor.');
        }

        // Nomor baris di Excel: judul kolom di baris 1, data mulai baris 2. Baris kosong tetap menghitung nomornya.
        $allRows = $sheets[0] ?? [];
        $numbers = [];
        foreach ($allRows as $index => $row) {
            if ($this->hasAnyValue($row)) {
                $numbers[] = $index + 2;
            }
        }

        $existingBarcodes = $this->existing($store, 'barcode');
        $existingSkus = $this->existing($store, 'sku');

        $rows = [];
        $seenBarcode = [];
        $seenSku = [];

        foreach ($raw as $i => $row) {
            $line = $numbers[$i] ?? ($i + 2);
            $reasons = [];

            $name = $this->text($row['nama'] ?? null);
            $barcode = $this->identifier($row['barcode'] ?? null);
            $sku = $this->identifier($row['sku'] ?? null);
            $category = $this->text($row['kategori'] ?? null);
            $unit = $this->text($row['satuan_dasar'] ?? null) ?: 'pcs';

            if ($name === '') {
                $reasons[] = 'Nama kosong';
            }
            if ($barcode === '') {
                $reasons[] = 'Barcode kosong';
            }
            if (mb_strlen($unit) > 50) {
                $reasons[] = 'Satuan dasar maksimal 50 karakter';
            }

            [$purchase, $problem] = $this->money($row['harga_beli'] ?? null, 'Harga beli', required: true);
            $problem && $reasons[] = $problem;
            [$selling, $problem] = $this->money($row['harga_jual'] ?? null, 'Harga jual', required: true);
            $problem && $reasons[] = $problem;
            [$member, $problem] = $this->money($row['harga_anggota'] ?? null, 'Harga anggota', required: false);
            $problem && $reasons[] = $problem;
            [$stock, $problem] = $this->wholeNumber($row['stok_awal'] ?? $row['stok'] ?? null);
            $problem && $reasons[] = $problem;

            if ($barcode !== '' && isset($seenBarcode[$barcode])) {
                $reasons[] = "Barcode ganda dengan baris {$seenBarcode[$barcode]}";
            }
            if ($sku !== '' && isset($seenSku[$sku])) {
                $reasons[] = "SKU ganda dengan baris {$seenSku[$sku]}";
            }
            $barcode !== '' && $seenBarcode[$barcode] ??= $line;
            $sku !== '' && $seenSku[$sku] ??= $line;

            $status = self::STATUS_NEW;
            if ($reasons !== []) {
                $status = self::STATUS_ERROR;
            } elseif (isset($existingBarcodes[mb_strtolower($barcode)]) || ($sku !== '' && isset($existingSkus[mb_strtolower($sku)]))) {
                $status = self::STATUS_SKIPPED;
                $reasons[] = 'Produk sudah ada di toko, tidak ditimpa';
            }

            $rows[] = [
                'line' => $line,
                'status' => $status,
                'reasons' => $reasons,
                'sku' => $sku,
                'barcode' => $barcode,
                'name' => $name,
                'category' => $category,
                'unit' => $unit,
                'purchase_price' => $purchase,
                'selling_price' => $selling,
                'member_selling_price' => $member,
                'stock' => $stock,
            ];
        }

        return ['rows' => $rows, 'summary' => $this->summarize($store, $rows)];
    }

    /**
     * Simpan baris berstatus "new". Dicek ulang di dalam transaksi, jadi mengunggah berkas yang sama dua kali
     * tidak menggandakan produk atau stok.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, skipped: int, stock_value: float}
     */
    public function commit(Store $store, array $rows, ?User $actor = null): array
    {
        $this->assertOfficial($store);

        $created = 0;
        $skipped = 0;
        $value = 0.0;
        $batch = 'IMPOR-'.now()->format('Ymd-His');
        $movements = app(StockMovementService::class);

        DB::transaction(function () use ($store, $rows, $actor, $batch, $movements, &$created, &$skipped, &$value): void {
            $categories = [];

            foreach ($rows as $row) {
                if (($row['status'] ?? null) !== self::STATUS_NEW) {
                    continue;
                }

                $exists = Product::withTrashed()
                    ->where('cooperative_id', $store->cooperative_id)
                    ->where(function ($query) use ($row): void {
                        $query->where('barcode', $row['barcode']);
                        if ($row['sku'] !== '') {
                            $query->orWhere('sku', $row['sku']);
                        }
                    })
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                $type = in_array($store->store_type, ['grocery', 'pharmacy', 'general'], true) ? $store->store_type : 'general';

                $product = Product::query()->create([
                    'cooperative_id' => $store->cooperative_id,
                    'store_id' => $store->id,
                    'sku' => $row['sku'] !== '' ? $row['sku'] : null,
                    'barcode' => $row['barcode'],
                    'name' => $row['name'],
                    'unit' => $row['unit'],
                    'purchase_price' => $row['purchase_price'],
                    'selling_price' => $row['selling_price'],
                    'member_selling_price' => $row['member_selling_price'],
                    'stock_quantity' => $row['stock'],
                    'type' => $type,
                    'is_active' => true,
                ]);

                if ($row['category'] !== '') {
                    $key = mb_strtolower($row['category']);
                    $categories[$key] ??= ProductCategory::query()->firstOrCreate(
                        ['cooperative_id' => $store->cooperative_id, 'name' => $row['category']],
                        ['type' => $type, 'is_active' => true],
                    );
                    $product->categories()->attach($categories[$key]->id);
                }

                if ($row['stock'] > 0) {
                    // Stok awal membentuk lapisan FIFO berharga beli supaya produk langsung bisa dijual.
                    // Tidak ada jurnal pembelian: nilainya masuk lewat saldo awal persediaan di pembukuan.
                    ProductStockLayer::query()->create([
                        'product_id' => $product->id,
                        'cooperative_id' => $store->cooperative_id,
                        'quantity_remaining' => $row['stock'],
                        'unit_cost' => round((float) $row['purchase_price'], 2),
                        'inventory_item_id' => null,
                        'opened_at' => now(),
                    ]);

                    $movements->record($product, StockMovement::TYPE_OPENING, (int) $row['stock'], null, $batch, $actor, 'Stok awal impor Excel');
                    $value += $row['stock'] * (float) $row['purchase_price'];
                }

                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped, 'stock_value' => round($value, 2)];
    }

    private function assertOfficial(Store $store): void
    {
        if (! $store->is_official) {
            throw new RuntimeException('Impor produk hanya untuk toko resmi koperasi.');
        }
    }

    /**
     * @return array<string, true> Nilai kolom (huruf kecil) yang sudah dipakai produk koperasi, termasuk yang dihapus sementara.
     */
    private function existing(Store $store, string $column): array
    {
        return Product::withTrashed()
            ->where('cooperative_id', $store->cooperative_id)
            ->whereNotNull($column)
            ->pluck($column)
            ->mapWithKeys(fn ($value): array => [mb_strtolower((string) $value) => true])
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function summarize(Store $store, array $rows): array
    {
        $new = array_filter($rows, fn (array $row): bool => $row['status'] === self::STATUS_NEW);
        $known = ProductCategory::query()->where('cooperative_id', $store->cooperative_id)->pluck('name')
            ->map(fn (string $name): string => mb_strtolower($name))->all();

        $newCategories = collect($new)->pluck('category')->filter()
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->reject(fn (string $name): bool => in_array(mb_strtolower($name), $known, true))
            ->values()->all();

        return [
            'total' => count($rows),
            'new' => count($new),
            'skipped' => count(array_filter($rows, fn (array $row): bool => $row['status'] === self::STATUS_SKIPPED)),
            'error' => count(array_filter($rows, fn (array $row): bool => $row['status'] === self::STATUS_ERROR)),
            'new_categories' => $newCategories,
            'stock_value' => round(collect($new)->sum(fn (array $row): float => $row['stock'] * (float) $row['purchase_price']), 2),
        ];
    }

    /** @param  array<string, mixed>  $row */
    private function hasAnyValue(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    private function text(mixed $value): string
    {
        return $value === null ? '' : trim((string) $value);
    }

    /** SKU dan barcode: angka dari Excel (mis. 8999999.0) dibaca sebagai teks tanpa desimal. */
    private function identifier(mixed $value): string
    {
        if (is_float($value) && $value == floor($value) && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        return $this->text($value);
    }

    /** @return array{0: float|null, 1: string|null} */
    private function money(mixed $value, string $label, bool $required): array
    {
        $number = $this->number($value);

        if ($number === null && $this->text($value) === '') {
            return [null, $required ? "{$label} kosong" : null];
        }

        if ($number === null) {
            return [null, "{$label} bukan angka"];
        }

        if ($number < 0) {
            return [null, "{$label} negatif"];
        }

        return [round($number, 2), null];
    }

    /** @return array{0: int, 1: string|null} */
    private function wholeNumber(mixed $value): array
    {
        if ($this->text($value) === '') {
            return [0, null];
        }

        $number = $this->number($value);

        if ($number === null) {
            return [0, 'Stok awal bukan angka'];
        }

        if ($number < 0) {
            return [0, 'Stok awal negatif'];
        }

        if ($number != floor($number)) {
            return [0, 'Stok awal bukan bilangan bulat'];
        }

        return [(int) $number, null];
    }

    /** Angka dari sel Excel atau teks berformat Indonesia ("Rp 1.250.000,50"). */
    private function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = preg_replace('/\s+|rp/i', '', $this->text($value)) ?? '';
        if ($text === '' || ! preg_match('/^-?[\d.,]+$/', $text)) {
            return null;
        }

        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $text)) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }
}
