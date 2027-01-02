<?php

declare(strict_types=1);

namespace App\Services;

use App\Exports\ProductImportTemplateExport;
use App\Imports\ProductImportWorkbook;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductStockLayer;
use App\Models\SimkopdesNationalProduct;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Impor produk dan stok awal dari Excel untuk toko resmi. Dua tahap: analyze() hanya membaca dan memeriksa
 * (tidak menyimpan apa pun), commit() menyimpan baris yang lolos. Produk yang sudah ada dilewati, tidak ditimpa.
 */
class ProductImportService
{
    public const MAX_ROWS = 2000;

    /** Batas baris lembar Satuan Lain dan Harga Grosir. */
    public const MAX_DETAIL_ROWS = 6000;

    /** Batas kolom angka di basis data. */
    private const MAX_NUMBER = 4_294_967_295;

    private const MAX_STOCK = 2_147_483_647;

    /** Tanpa sen, karena PHP membulatkan 9.999.999.999.999,99 ke atas saat menyimpan. */
    private const MAX_MONEY = 9_999_999_999_999;

    private const MAX_WEIGHT = 99_999_999.99;

    public const STATUS_NEW = 'new';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_ERROR = 'error';

    /**
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function analyze(Store $store, string $path): array
    {
        $this->assertOfficial($store);

        $workbook = new ProductImportWorkbook(IOFactory::createReaderForFile($path)->listWorksheetNames($path));
        $sheets = Excel::toArray($workbook, $path);
        $read = fn (string $title, int $limit): array => $this->numberedRows($sheets[$workbook->position($title)] ?? [], $title, $limit);

        $raw = $read(ProductImportTemplateExport::SHEET_PRODUCTS, self::MAX_ROWS);
        $details = $this->readDetails(
            $read(ProductImportTemplateExport::SHEET_UNITS, self::MAX_DETAIL_ROWS),
            $read(ProductImportTemplateExport::SHEET_TIERS, self::MAX_DETAIL_ROWS),
        );

        $existingBarcodes = $this->existing($store, 'barcode');
        $existingSkus = $this->existing($store, 'sku');

        $rows = [];
        $seenBarcode = [];
        $seenSku = [];

        foreach ($raw as $line => $row) {
            $reasons = [];

            $name = $this->text($row['nama'] ?? null);
            $barcode = $this->identifier($row['barcode'] ?? null);
            $sku = $this->identifier($row['sku'] ?? null);
            $categories = $this->categories($row['kategori'] ?? null);
            $unit = $this->text($row['satuan_dasar'] ?? null) ?: 'pcs';

            if ($name === '') {
                $reasons[] = 'Nama kosong';
            }
            if ($barcode === '') {
                $reasons[] = 'Barcode kosong';
            }
            foreach (['Nama' => [$name, 200], 'Barcode' => [$barcode, 100], 'SKU' => [$sku, 100]] as $label => [$value, $limit]) {
                if (mb_strlen($value) > $limit) {
                    $reasons[] = "{$label} maksimal {$limit} karakter";
                }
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
            $problem = $this->memberPriceProblem($selling, $member);
            $problem && $reasons[] = $problem;
            [$stock, $problem] = $this->wholeNumber($row['stok_awal'] ?? $row['stok'] ?? null, 'Stok awal');
            $problem ??= $stock > self::MAX_STOCK ? 'Stok awal terlalu besar' : null;
            $problem && $reasons[] = $problem;
            [$weight, $problem] = $this->money($row['berat_kg'] ?? null, 'Berat', required: false, max: self::MAX_WEIGHT);
            $problem && $reasons[] = $problem;
            [$expiry, $problem] = $this->date($row['tanggal_kedaluwarsa'] ?? null);
            $problem && $reasons[] = $problem;
            [$prescription, $problem] = $this->choice($row['perlu_resep'] ?? null, 'Perlu Resep', 'Ya', 'Tidak', default: false);
            $problem && $reasons[] = $problem;
            [$featured, $problem] = $this->choice($row['produk_unggulan'] ?? null, 'Produk Unggulan', 'Ya', 'Tidak', default: false);
            $problem && $reasons[] = $problem;
            [$active, $problem] = $this->choice($row['status'] ?? null, 'Status', 'Aktif', 'Nonaktif', default: true);
            $problem && $reasons[] = $problem;

            if ($prescription && $store->store_type !== 'pharmacy') {
                $reasons[] = 'Perlu Resep hanya untuk toko apotek';
            }

            $nationalCode = $this->identifier($row['kode_produk_nasional'] ?? null);
            if ($nationalCode !== '' && ! $this->isKnownNationalCode($nationalCode)) {
                $reasons[] = "Kode Produk Nasional {$nationalCode} tidak dikenal, kosongkan bila tidak tahu";
            }

            if ($barcode !== '' && isset($seenBarcode[$barcode])) {
                $reasons[] = "Barcode ganda dengan baris {$seenBarcode[$barcode]}";
            }
            if ($sku !== '' && isset($seenSku[$sku])) {
                $reasons[] = "SKU ganda dengan baris {$seenSku[$sku]}";
            }
            $barcode !== '' && $seenBarcode[$barcode] ??= $line;
            $sku !== '' && $seenSku[$sku] ??= $line;

            // Satuan dan harga grosirnya menempel ke baris pertama dengan barcode itu.
            $key = mb_strtolower($barcode);
            $units = $tiers = [];
            if ($barcode !== '' && $seenBarcode[$barcode] === $line) {
                [$units, $tiers, $problems] = $this->attachDetails($details[$key] ?? [], $unit, $selling);
                unset($details[$key]);
                $reasons = [...$reasons, ...$problems];
            }

            $status = self::STATUS_NEW;
            if ($reasons !== []) {
                $status = self::STATUS_ERROR;
            } elseif (isset($existingBarcodes[mb_strtolower($barcode)]) || ($sku !== '' && isset($existingSkus[mb_strtolower($sku)]))) {
                $status = self::STATUS_SKIPPED;
                $reasons[] = 'Produk sudah ada di toko, tidak ditimpa';
            }

            $rows[] = [
                'sheet' => ProductImportTemplateExport::SHEET_PRODUCTS,
                'line' => $line,
                'status' => $status,
                'reasons' => $reasons,
                'sku' => $sku,
                'barcode' => $barcode,
                'name' => $name,
                'categories' => $categories,
                'unit' => $unit,
                'purchase_price' => $purchase,
                'selling_price' => $selling,
                'member_selling_price' => $member,
                'stock' => $stock,
                'weight' => $weight,
                'expiry_date' => $expiry,
                'description' => $this->text($row['deskripsi'] ?? null),
                'requires_prescription' => $prescription,
                'is_featured' => $featured,
                'is_active' => $active,
                'simkopdes_product_code' => $nationalCode !== '' ? $nationalCode : null,
                'units' => $units,
                'tiers' => $tiers,
            ];
        }

        $rows = [...$rows, ...$this->orphanRows($details)];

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
                    'weight' => $row['weight'],
                    'expiry_date' => $row['expiry_date'],
                    // Formulir produk menyimpan keterangan sebagai HTML, jadi teks dari Excel diamankan dulu.
                    'description' => $row['description'] !== '' ? '<p>'.nl2br(e($row['description']), false).'</p>' : null,
                    'requires_prescription' => $row['requires_prescription'],
                    'is_featured' => $row['is_featured'],
                    'is_active' => $row['is_active'],
                    'simkopdes_product_code' => $row['simkopdes_product_code'],
                ]);

                $categoryIds = [];
                foreach ($row['categories'] as $name) {
                    $key = mb_strtolower($name);
                    $categories[$key] ??= ProductCategory::query()->firstOrCreate(
                        ['cooperative_id' => $store->cooperative_id, 'name' => $name],
                        ['type' => $type, 'is_active' => true],
                    );
                    $categoryIds[] = $categories[$key]->id;
                }
                $product->categories()->attach(array_unique($categoryIds));

                $this->createUnits($product, $row);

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

        $newCategories = collect($new)->pluck('categories')->flatten()
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->reject(fn (string $name): bool => in_array(mb_strtolower($name), $known, true))
            ->values()->all();

        return [
            'total' => count($rows),
            'units' => collect($new)->sum(fn (array $row): int => count($row['units'])),
            'tiers' => collect($new)->sum(fn (array $row): int => count($row['tiers']) + collect($row['units'])->sum(fn (array $unit): int => count($unit['tiers']))),
            'new' => count($new),
            'skipped' => count(array_filter($rows, fn (array $row): bool => $row['status'] === self::STATUS_SKIPPED)),
            'error' => count(array_filter($rows, fn (array $row): bool => $row['status'] === self::STATUS_ERROR)),
            'new_categories' => $newCategories,
            'stock_value' => round(collect($new)->sum(fn (array $row): float => $row['stock'] * (float) $row['purchase_price']), 2),
        ];
    }

    /**
     * Baris berisi beserta nomornya di Excel: judul kolom di baris 1, data mulai baris 2.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function numberedRows(array $rows, string $sheet, int $limit): array
    {
        $numbered = [];

        foreach (array_values($rows) as $index => $row) {
            if ($this->hasAnyValue($row)) {
                $numbered[$index + 2] = $row;
            }
        }

        if (count($numbered) > $limit) {
            throw new RuntimeException("Lembar {$sheet} berisi ".count($numbered)." baris; maksimal {$limit} baris per impor.");
        }

        return $numbered;
    }

    /**
     * Baca lembar Satuan Lain dan Harga Grosir, dikelompokkan menurut barcode produknya.
     *
     * @param  array<int, array<string, mixed>>  $unitRows
     * @param  array<int, array<string, mixed>>  $tierRows
     * @return array<string, array{barcode: string, units: list<array<string, mixed>>, tiers: list<array<string, mixed>>}>
     */
    private function readDetails(array $unitRows, array $tierRows): array
    {
        $details = [];
        $add = function (string $kind, array $row, array $data) use (&$details): void {
            $barcode = $this->identifier($row['barcode_produk'] ?? null);
            $key = mb_strtolower($barcode);
            $details[$key] ??= ['barcode' => $barcode, 'units' => [], 'tiers' => []];
            $details[$key][$kind][] = $data;
        };

        foreach ($unitRows as $line => $row) {
            $label = $this->text($row['nama_satuan'] ?? null);
            $code = $this->text($row['kode_satuan'] ?? null) ?: mb_strtolower((string) Str::of($label)->before('(')->trim()->before(' '));
            [$factor, $factorProblem] = $this->wholeNumber($row['isi'] ?? null, 'Isi');
            [$selling, $sellingProblem] = $this->money($row['harga_jual'] ?? null, 'Harga jual', required: true);
            [$member, $memberProblem] = $this->money($row['harga_anggota'] ?? null, 'Harga anggota', required: false);

            $add('units', $row, [
                'line' => $line,
                'label' => $label,
                'unit' => $code,
                'conversion_factor' => $factor,
                'selling_price' => $selling,
                'member_selling_price' => $member,
                'problems' => array_values(array_filter([
                    $label === '' ? 'Nama satuan kosong' : null,
                    mb_strlen($label) > 100 ? 'Nama satuan maksimal 100 karakter' : null,
                    mb_strlen($code) > 50 ? 'Kode satuan maksimal 50 karakter' : null,
                    $factorProblem ?? ($factor < 2 ? 'Isi minimal 2 satuan dasar' : null),
                    $factor > self::MAX_NUMBER ? 'Isi terlalu besar' : null,
                    $sellingProblem,
                    $memberProblem,
                    $this->memberPriceProblem($selling, $member),
                ])),
            ]);
        }

        foreach ($tierRows as $line => $row) {
            [$minimum, $minimumProblem] = $this->wholeNumber($row['beli_minimal'] ?? null, 'Beli minimal');
            [$price, $priceProblem] = $this->money($row['harga'] ?? null, 'Harga', required: true);
            [$member, $memberProblem] = $this->money($row['harga_anggota'] ?? null, 'Harga anggota', required: false);

            $add('tiers', $row, [
                'line' => $line,
                'unit' => $this->text($row['satuan'] ?? null),
                'min_quantity' => $minimum,
                'price' => $price,
                'member_price' => $member,
                'problems' => array_values(array_filter([
                    $minimumProblem ?? ($minimum < 1 ? 'Beli minimal belum diisi' : null),
                    $minimum > self::MAX_NUMBER ? 'Beli minimal terlalu besar' : null,
                    $priceProblem,
                    $memberProblem,
                    $this->memberPriceProblem($price, $member),
                ])),
            ]);
        }

        return $details;
    }

    /**
     * Pasangkan satuan dan harga grosir ke satu produk, sekaligus mengumpulkan kesalahannya.
     *
     * @param  array{units?: list<array<string, mixed>>, tiers?: list<array<string, mixed>>}  $details
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<string>}
     */
    private function attachDetails(array $details, string $baseUnit, ?float $sellingPrice): array
    {
        $problems = [];
        $units = [];
        $baseTiers = [];
        $names = [mb_strtolower($baseUnit) => true];
        $report = function (string $sheet, array $row, array $messages) use (&$problems): void {
            foreach ($messages as $message) {
                $problems[] = "{$sheet} baris {$row['line']}: {$message}";
            }
        };

        foreach ($details['units'] ?? [] as $row) {
            $name = mb_strtolower($row['label']);
            $messages = $row['problems'];

            if ($name !== '' && isset($names[$name])) {
                $messages[] = "Satuan {$row['label']} sudah ada pada produk ini";
            }

            $names[$name] = true;
            $report(ProductImportTemplateExport::SHEET_UNITS, $row, $messages);
            $units[] = [...Arr::except($row, ['line', 'problems']), 'tiers' => []];
        }

        $seen = [];
        foreach ($details['tiers'] ?? [] as $row) {
            $messages = $row['problems'];
            $name = mb_strtolower($row['unit']);
            $target = null;

            if ($name !== '' && $name !== mb_strtolower($baseUnit)) {
                // Nama lengkap diutamakan; kodenya hanya dipakai bila cuma satu satuan yang memakainya.
                $matches = array_keys(array_filter($units, fn (array $unit): bool => mb_strtolower($unit['label']) === $name))
                    ?: array_keys(array_filter($units, fn (array $unit): bool => mb_strtolower($unit['unit']) === $name));

                if (count($matches) !== 1) {
                    $report(ProductImportTemplateExport::SHEET_TIERS, $row, [...$messages, $matches === []
                        ? "Satuan {$row['unit']} tidak ada di lembar Satuan Lain untuk produk ini"
                        : "Satuan {$row['unit']} ada lebih dari satu, tulis Nama Satuan lengkapnya"]);

                    continue;
                }

                $target = $matches[0];
            }

            $normalPrice = $target === null ? $sellingPrice : $units[$target]['selling_price'];
            if ($row['price'] !== null && $normalPrice !== null && $row['price'] > $normalPrice) {
                $messages[] = 'Harga grosir lebih besar dari harga jual satuannya';
            }

            $key = ($target ?? 'dasar').':'.$row['min_quantity'];
            if (isset($seen[$key])) {
                $messages[] = "Beli minimal {$row['min_quantity']} sudah ada di baris {$seen[$key]}";
            }
            $seen[$key] ??= $row['line'];

            $report(ProductImportTemplateExport::SHEET_TIERS, $row, $messages);
            $tier = Arr::only($row, ['min_quantity', 'price', 'member_price']);
            $target === null ? $baseTiers[] = $tier : $units[$target]['tiers'][] = $tier;
        }

        return [$units, $baseTiers, $problems];
    }

    /**
     * Satuan atau harga grosir yang barcode-nya tidak ada di lembar Produk.
     *
     * @param  array<string, array{barcode: string, units: list<array<string, mixed>>, tiers: list<array<string, mixed>>}>  $details
     * @return list<array<string, mixed>>
     */
    private function orphanRows(array $details): array
    {
        $rows = [];

        foreach ($details as $detail) {
            foreach (['units' => ProductImportTemplateExport::SHEET_UNITS, 'tiers' => ProductImportTemplateExport::SHEET_TIERS] as $kind => $sheet) {
                foreach ($detail[$kind] as $row) {
                    $rows[] = [
                        'sheet' => $sheet,
                        'line' => $row['line'],
                        'status' => self::STATUS_ERROR,
                        'reasons' => [$detail['barcode'] === '' ? 'Barcode Produk kosong' : 'Barcode Produk tidak ada di lembar Produk'],
                        'sku' => '',
                        'barcode' => $detail['barcode'],
                        'name' => $row['label'] ?? $row['unit'],
                        'categories' => [],
                        'purchase_price' => null,
                        'selling_price' => $row['selling_price'] ?? $row['price'] ?? null,
                        'stock' => 0,
                        'units' => [],
                        'tiers' => [],
                    ];
                }
            }
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $row */
    private function createUnits(Product $product, array $row): void
    {
        $product->ensureDefaultUnit()->tiers()->createMany($row['tiers']);

        foreach ($row['units'] as $index => $unit) {
            $product->units()->create([
                ...Arr::except($unit, ['tiers']),
                'cooperative_id' => $product->cooperative_id,
                'is_default' => false,
                'is_active' => true,
                'sort_order' => $index + 1,
            ])->tiers()->createMany($unit['tiers']);
        }
    }

    /** @return list<string> */
    private function categories(mixed $value): array
    {
        return collect(explode(',', $this->text($value)))
            ->map(fn (string $name): string => trim($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->values()
            ->all();
    }

    private function memberPriceProblem(?float $price, ?float $member): ?string
    {
        return $price !== null && $member !== null && $member > $price ? 'Harga anggota lebih besar dari harga jual' : null;
    }

    private function isKnownNationalCode(string $code): bool
    {
        return SimkopdesNationalProduct::query()->where('product_code', $code)->exists();
    }

    /** @return array{0: bool, 1: string|null} */
    private function choice(mixed $value, string $label, string $yes, string $no, bool $default): array
    {
        return match (mb_strtolower($this->text($value))) {
            '' => [$default, null],
            mb_strtolower($yes) => [true, null],
            mb_strtolower($no) => [false, null],
            default => [$default, "{$label} harus {$yes} atau {$no}"],
        };
    }

    /**
     * Tanggal dari sel tanggal Excel, atau teks 2027-10-31 dan 31/10/2027.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function date(mixed $value): array
    {
        $text = $this->text($value);

        if ($text === '') {
            return [null, null];
        }

        if (is_int($value) || is_float($value)) {
            $date = $value >= 1 && $value < 2958466 ? ExcelDate::excelToDateTimeObject($value)->format('Y-m-d') : null;

            return [$date, $date === null ? 'Tanggal kedaluwarsa tidak sah' : null];
        }

        $parts = match (true) {
            (bool) preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $match) => [$match[1], $match[2], $match[3]],
            (bool) preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $text, $match) => [$match[3], $match[2], $match[1]],
            default => null,
        };

        return $parts !== null && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])
            ? [sprintf('%04d-%02d-%02d', ...$parts), null]
            : [null, 'Tanggal kedaluwarsa tidak sah, contoh yang benar 2027-10-31'];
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
    private function money(mixed $value, string $label, bool $required, float $max = self::MAX_MONEY): array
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

        if ($number > $max) {
            return [null, "{$label} terlalu besar"];
        }

        return [round($number, 2), null];
    }

    /** @return array{0: int, 1: string|null} */
    private function wholeNumber(mixed $value, string $label): array
    {
        if ($this->text($value) === '') {
            return [0, null];
        }

        $number = $this->number($value);

        if ($number === null) {
            return [0, "{$label} bukan angka"];
        }

        if ($number < 0) {
            return [0, "{$label} negatif"];
        }

        if ($number != floor($number)) {
            return [0, "{$label} bukan bilangan bulat"];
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

        // Titik dibaca pemisah ribuan, kecuali angkanya diawali nol: "0.250" adalah seperempat.
        if (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $text)) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }
}
