<?php

use App\Enums\CooperativeType;
use App\Exports\ProductExport;
use App\Exports\ProductImportTemplateExport;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductStockLayer;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\ProductFifoStockService;
use App\Services\ProductImportService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

/** Tulis berkas Excel sesuai templat; baris = [sku, barcode, nama, kategori, satuan, harga beli, harga jual, harga anggota, stok]. */
function importWorkbook(array $rows): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(ProductImportTemplateExport::HEADINGS, null, 'A1');
    $sheet->fromArray($rows, null, 'A2');

    $path = tempnam(sys_get_temp_dir(), 'impor').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

/** Berkas berisi lembar Produk, Satuan Lain, dan Harga Grosir. */
function importWorkbookWithUnits(array $products, array $units, array $tiers = []): string
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->removeSheetByIndex(0);

    // Urutan lembar sengaja dibalik: lembar dicari menurut namanya.
    foreach ([
        ['Harga Grosir', ProductImportTemplateExport::TIER_HEADINGS, $tiers],
        ['satuan lain', ProductImportTemplateExport::UNIT_HEADINGS, $units],
        ['Produk', ProductImportTemplateExport::HEADINGS, $products],
    ] as [$title, $headings, $rows]) {
        $sheet = $spreadsheet->createSheet()->setTitle($title);
        $sheet->fromArray([$headings, ...$rows]);
    }

    $path = tempnam(sys_get_temp_dir(), 'impor').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function goodRows(): array
{
    return [
        ['SKU-1', '8990001', 'Mie Instan', 'Makanan', 'pcs', 2000, 3000, 2800, 120],
        ['', '8990002', 'Beras 5 kg', 'Sembako', 'karung', 58000, 65000, '', 20],
        ['', '8990003', 'Garam', '', '', 1000, 1500, '', ''],
    ];
}

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Impor',
        'slug' => 'koperasi-impor',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Resmi',
        'slug' => 'toko-resmi',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);
    $this->service = app(ProductImportService::class);
});

it('menampilkan pratinjau baris baru, bermasalah, dan dilewati tanpa menyimpan apa pun', function () {
    Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Sudah Ada',
        'sku' => 'ADA-1',
        'barcode' => '8990009',
        'unit' => 'pcs',
        'stock_quantity' => 0,
        'is_active' => true,
    ]);
    $before = Product::count();

    $path = importWorkbook([
        ['SKU-1', '8990001', 'Mie Instan', 'Makanan', 'pcs', 2000, 3000, 2800, 120],
        ['', '8990002', '', 'Sembako', 'pcs', 1000, 1500, '', 5],
        ['', '8990003', 'Harga Minus', '', 'pcs', -1, 1500, '', 5],
        ['', '8990004', 'Stok Desimal', '', 'pcs', 1000, 1500, '', 2.5],
        ['SKU-1', '8990005', 'SKU Kembar', '', 'pcs', 1000, 1500, '', 1],
        ['', '8990001', 'Barcode Kembar', '', 'pcs', 1000, 1500, '', 1],
        ['', '8990009', 'Duplikat Barang Lama', '', 'pcs', 1000, 1500, '', 1],
        ['', '', 'Tanpa Barcode', '', 'pcs', 1000, 1500, '', 1],
    ]);

    $result = $this->service->analyze($this->store, $path);
    $byLine = collect($result['rows'])->keyBy('line');

    expect($byLine[2]['status'])->toBe('new')
        ->and($byLine[3]['status'])->toBe('error')->and($byLine[3]['reasons'])->toContain('Nama kosong')
        ->and($byLine[4]['reasons'])->toContain('Harga beli negatif')
        ->and($byLine[5]['reasons'])->toContain('Stok awal bukan bilangan bulat')
        ->and($byLine[6]['reasons'])->toContain('SKU ganda dengan baris 2')
        ->and($byLine[7]['reasons'])->toContain('Barcode ganda dengan baris 2')
        ->and($byLine[8]['status'])->toBe('skipped')
        ->and($byLine[9]['reasons'])->toContain('Barcode kosong')
        ->and($result['summary'])->toMatchArray(['new' => 1, 'skipped' => 1, 'error' => 6, 'stock_value' => 240000.0]);

    expect(Product::count())->toBe($before)
        ->and(ProductStockLayer::count())->toBe(0)
        ->and(ProductCategory::count())->toBe(0);
});

it('menyimpan produk, kategori, dan stok awal sebagai lapisan FIFO tanpa jurnal pembelian', function () {
    $analysis = $this->service->analyze($this->store, importWorkbook(goodRows()));
    $actor = User::factory()->create(['name' => 'Petugas Impor']);

    $result = $this->service->commit($this->store, $analysis['rows'], $actor);

    expect($result)->toMatchArray(['created' => 3, 'skipped' => 0, 'stock_value' => 1400000.0]);

    $mie = Product::where('barcode', '8990001')->sole();
    expect($mie->sku)->toBe('SKU-1')
        ->and($mie->stock_quantity)->toBe(120)
        ->and((float) $mie->purchase_price)->toBe(2000.0)
        ->and((float) $mie->member_selling_price)->toBe(2800.0)
        ->and($mie->categories()->pluck('name')->all())->toBe(['Makanan']);

    $garam = Product::where('barcode', '8990003')->sole();
    expect($garam->unit)->toBe('pcs')->and($garam->stock_quantity)->toBe(0)->and($garam->sku)->not->toBeEmpty();

    // Lapisan FIFO sama dengan stok, berharga beli, sehingga produk langsung bisa dijual.
    expect((int) ProductStockLayer::where('product_id', $mie->id)->sum('quantity_remaining'))->toBe(120)
        ->and((float) ProductStockLayer::where('product_id', $mie->id)->sole()->unit_cost)->toBe(2000.0);

    $cost = app(ProductFifoStockService::class)->consumeFifoLayers($mie, 5);
    expect($cost['weighted_unit_cost'])->toBe(2000.0);

    // Bukan pembelian tunai: tidak ada dokumen Inventory maupun jurnal.
    expect(Inventory::count())->toBe(0)->and(JournalEntry::count())->toBe(0);

    $movement = StockMovement::where('product_id', $mie->id)->sole();
    expect($movement->type)->toBe('opening')->and($movement->quantity_change)->toBe(120)
        ->and($movement->actor_name)->toBe('Petugas Impor');
});

it('tidak menggandakan produk atau stok bila berkas yang sama diunggah dua kali', function () {
    $path = importWorkbook(goodRows());

    $first = $this->service->analyze($this->store, $path);
    $this->service->commit($this->store, $first['rows']);

    $second = $this->service->analyze($this->store, $path);
    $result = $this->service->commit($this->store, $second['rows']);

    expect($second['summary'])->toMatchArray(['new' => 0, 'skipped' => 3])
        ->and($result['created'])->toBe(0)
        ->and(Product::count())->toBe(3)
        ->and((int) ProductStockLayer::sum('quantity_remaining'))->toBe(140);

    // Pratinjau lama yang dikirim ulang pun tidak menggandakan.
    $replay = $this->service->commit($this->store, $first['rows']);
    expect($replay)->toMatchArray(['created' => 0, 'skipped' => 3])->and(Product::count())->toBe(3);
});

it('hanya menerima toko resmi dan membatasi jumlah baris', function () {
    $regular = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Warga',
        'slug' => 'toko-warga',
        'store_type' => 'grocery',
        'is_official' => false,
        'is_active' => true,
    ]);

    expect(fn () => $this->service->analyze($regular, importWorkbook(goodRows())))->toThrow(RuntimeException::class, 'toko resmi');

    $many = array_map(fn (int $i): array => ['', "BC{$i}", "Produk {$i}", '', 'pcs', 1, 2, '', 0], range(1, ProductImportService::MAX_ROWS + 1));
    expect(fn () => $this->service->analyze($this->store, importWorkbook($many)))->toThrow(RuntimeException::class, 'maksimal');
});

it('membaca angka berformat Indonesia dan barcode numerik dari Excel', function () {
    $path = importWorkbook([
        ['', 8990011000123, 'Format Angka', '', 'pcs', 'Rp 1.250,50', 'Rp 2.500', '', '10'],
    ]);

    $row = $this->service->analyze($this->store, $path)['rows'][0];

    expect($row['status'])->toBe('new')
        ->and($row['barcode'])->toBe('8990011000123')
        ->and($row['purchase_price'])->toBe(1250.5)
        ->and($row['selling_price'])->toBe(2500.0)
        ->and($row['stock'])->toBe(10);
});

it('menahan produk yang satuan atau harga grosirnya salah dan menunjuk barisnya', function (array $units, array $tiers, string $reason) {
    $product = ['', '8990001', 'Mie Instan', '', 'pcs', 2000, 3000, '', 0];
    $row = $this->service->analyze($this->store, importWorkbookWithUnits([$product], $units, $tiers))['rows'][0];

    expect($row['status'])->toBe('error')->and($row['reasons'])->toContain($reason);
})->with([
    'isi satu' => [[['8990001', 'Dus', 'dus', 1, 100000, '']], [], 'Satuan Lain baris 2: Isi minimal 2 satuan dasar'],
    'harga jual kosong' => [[['8990001', 'Dus', 'dus', 40, '', '']], [], 'Satuan Lain baris 2: Harga jual kosong'],
    'satuan kembar' => [[['8990001', 'Dus', '', 40, 100000, ''], ['8990001', 'dus', '', 20, 50000, '']], [], 'Satuan Lain baris 3: Satuan dus sudah ada pada produk ini'],
    'sama dengan satuan dasar' => [[['8990001', 'Pcs', '', 40, 100000, '']], [], 'Satuan Lain baris 2: Satuan Pcs sudah ada pada produk ini'],
    'satuan grosir tidak ada' => [[], [['8990001', 'Dus', 5, 90000, '']], 'Harga Grosir baris 2: Satuan Dus tidak ada di lembar Satuan Lain untuk produk ini'],
    'kode satuan ganda' => [[['8990001', 'Dus (20)', 'dus', 20, 50000, ''], ['8990001', 'Dus (40)', 'dus', 40, 90000, '']], [['8990001', 'dus', 5, 40000, '']], 'Harga Grosir baris 2: Satuan dus ada lebih dari satu, tulis Nama Satuan lengkapnya'],
    'grosir lebih mahal' => [[], [['8990001', '', 10, 3500, '']], 'Harga Grosir baris 2: Harga grosir lebih besar dari harga jual satuannya'],
    'beli minimal kembar' => [[], [['8990001', '', 10, 2900, ''], ['8990001', 'pcs', 10, 2800, '']], 'Harga Grosir baris 3: Beli minimal 10 sudah ada di baris 2'],
    'anggota lebih mahal' => [[], [['8990001', '', 10, 2900, 2950]], 'Harga Grosir baris 2: Harga anggota lebih besar dari harga jual'],
]);

it('menampilkan satuan yang barcode-nya tidak ada di lembar Produk tanpa menahan produk lain', function () {
    $result = $this->service->analyze($this->store, importWorkbookWithUnits(
        [['', '8990001', 'Mie Instan', '', 'pcs', 2000, 3000, '', 0]],
        [['8990001', 'Dus isi 40', '', 40, 100000, ''], ['999', 'Dus', 'dus', 40, 100000, '']],
        [['', '', 5, 2900, '']],
    ));

    expect($result['summary'])->toMatchArray(['new' => 1, 'error' => 2, 'units' => 1])
        ->and($result['rows'][0]['units'][0])->toMatchArray(['label' => 'Dus isi 40', 'unit' => 'dus'])
        ->and($result['rows'][1])->toMatchArray(['sheet' => 'Satuan Lain', 'line' => 3, 'reasons' => ['Barcode Produk tidak ada di lembar Produk']])
        ->and($result['rows'][2])->toMatchArray(['sheet' => 'Harga Grosir', 'line' => 2, 'reasons' => ['Barcode Produk kosong']]);

    expect($this->service->commit($this->store, $result['rows'])['created'])->toBe(1);
});

it('membaca kolom tambahan dan menolak isian yang tidak sah', function () {
    $base = fn (string $barcode, array $extra): array => ['', $barcode, 'Produk '.$barcode, '', 'pcs', 1000, 1500, '', 0, ...$extra];
    $rows = $this->service->analyze($this->store, importWorkbook([
        $base('1', [1.5, 46327, '<b>Manis</b>', 'Tidak', 'ya', 'nonaktif']),
        $base('2', ['', '31/10/2027']),
        $base('3', ['', '31/02/2027']),
        $base('4', ['', '', '', 'Ya']),
        $base('5', ['', '', '', '', 'mungkin']),
        $base('6', ['', '', '', '', '', '', 'TIDAK-ADA']),
    ]))['rows'];

    expect($rows[0])->toMatchArray(['status' => 'new', 'weight' => 1.5, 'expiry_date' => '2026-11-01', 'is_featured' => true, 'is_active' => false])
        ->and($rows[1])->toMatchArray(['status' => 'new', 'expiry_date' => '2027-10-31', 'is_active' => true])
        ->and($rows[2]['reasons'][0])->toStartWith('Tanggal kedaluwarsa tidak sah')
        ->and($rows[3]['reasons'])->toBe(['Perlu Resep hanya untuk toko apotek'])
        ->and($rows[4]['reasons'])->toBe(['Produk Unggulan harus Ya atau Tidak'])
        ->and($rows[5]['reasons'][0])->toContain('TIDAK-ADA tidak dikenal');

    $this->service->commit($this->store, $rows);
    expect(Product::where('barcode', '1')->sole()->description)->toBe('<p>&lt;b&gt;Manis&lt;/b&gt;</p>');
});

it('menolak angka yang melebihi batas dan membaca berat berawalan nol sebagai desimal', function () {
    $rows = $this->service->analyze($this->store, importWorkbook([
        ['', 'A1', 'Harga', '', 'pcs', 1000, 99999999999999999, '', 0],
        ['', 'A2', 'Stok', '', 'pcs', 1000, 1500, '', 99999999999],
        ['', 'A3', 'Berat', '', 'pcs', 1000, 1500, '', 0, 999999999],
        ['', 'A4', 'Ringan', '', 'pcs', 1000, 1500, '', 0, '0.250 '],
        ['', 'A5', 'Ribuan', '', 'pcs', '1.000 ', '1.250.000 ', '', 0],
        ['', 'A6', 'Tepat di batas', '', 'pcs', 1000, 9999999999999, '', 2147483647, 99999999.99],
    ]))['rows'];

    expect(array_column($rows, 'reasons'))->toBe([['Harga jual terlalu besar'], ['Stok awal terlalu besar'], ['Berat terlalu besar'], [], [], []])
        ->and($rows[3]['weight'])->toBe(0.25)
        ->and($rows[4])->toMatchArray(['purchase_price' => 1000.0, 'selling_price' => 1250000.0])
        // Yang lolos pratinjau harus benar-benar bisa disimpan.
        ->and($this->service->commit($this->store, $rows)['created'])->toBe(3);
});

describe('halaman impor', function () {
    beforeEach(function () {
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->ops()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->cooperative, isQuiet: true);
    });

    it('membaca berkas walau unggahan sementara disimpan di S3, bukan di folder lokal', function () {
        $disk = Storage::fake('tmp-for-tests');
        Storage::set('tmp-for-tests', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig()) extends FilesystemAdapter
        {
            public function path($path): string
            {
                return $path;
            }
        });

        Livewire::test(ImportProducts::class)
            ->set('file', [UploadedFile::fake()->createWithContent('produk.xlsx', file_get_contents(importWorkbook(goodRows())))])
            ->call('check')
            ->assertSet('summary.new', 3);
    });

    it('memeriksa berkas lalu menyimpan sekali saja walau tombol ditekan dua kali', function () {
        $upload = UploadedFile::fake()->createWithContent('produk.xlsx', file_get_contents(importWorkbook(goodRows())));

        $page = Livewire::test(ImportProducts::class)
            ->assertSet('storeId', $this->store->id)
            ->set('file', [$upload])
            ->call('check')
            ->assertSet('summary.new', 3)
            ->assertSet('summary.error', 0);

        expect(Product::count())->toBe(0);

        $page->call('import')->assertSet('result.created', 3)->assertSee(['Belum masuk pembukuan', 'Input Saldo Awal']);
        $page->call('import');

        expect(Product::count())->toBe(3)->and((int) ProductStockLayer::sum('quantity_remaining'))->toBe(140);
    });

    it('menolak impor tanpa berkas atau toko', function () {
        Livewire::test(ImportProducts::class)
            ->set('storeId', null)
            ->call('check')
            ->assertHasErrors(['file', 'storeId'])
            ->set('storeId', $this->store->id)
            ->set('file', [UploadedFile::fake()->createWithContent('produk.xlsx', file_get_contents(importWorkbook(goodRows())))])
            ->call('check')
            ->assertHasNoErrors()
            ->assertSet('summary.new', 3);
    });

    it('menyediakan templat di halaman impor yang bisa langsung diimpor kembali', function () {
        Livewire::test(ImportProducts::class)->assertActionVisible('downloadTemplate');

        // Contoh di templat lolos pemeriksaan impor apa adanya.
        $path = tempnam(sys_get_temp_dir(), 'templat').'.xlsx';
        file_put_contents($path, Excel::raw(new ProductImportTemplateExport, Maatwebsite\Excel\Excel::XLSX));

        $analysis = $this->service->analyze($this->store, $path);

        expect($analysis['summary'])->toMatchArray(['new' => 1, 'error' => 0, 'skipped' => 0, 'units' => 1, 'tiers' => 1]);

        $this->service->commit($this->store, $analysis['rows']);

        $noodle = Product::where('barcode', '8999999000011')->sole();
        [$base, $box] = $noodle->units()->with('tiers')->orderBy('sort_order')->get()->all();

        expect($noodle->categories()->pluck('name')->all())->toEqualCanonicalizing(['Makanan', 'Mie'])
            ->and((float) $noodle->weight)->toBe(0.09)
            ->and($noodle->expiry_date->isFuture())->toBeTrue()
            ->and($noodle->description)->toBe('<p>Mie goreng rasa original</p>')
            ->and($noodle->is_featured)->toBeTrue()
            ->and([$base->label, $base->is_default, $base->conversion_factor])->toBe(['Pcs', true, 1])
            ->and([$box->label, $box->unit, $box->conversion_factor, $box->is_default])->toBe(['Dus (40 pcs)', 'dus', 40, false])
            ->and($box->effectivePrice(1, null))->toBe(112000.0)
            ->and($box->effectivePrice(5, null))->toBe(110000.0)
            ->and($box->effectivePrice(5, 1))->toBe(108000.0);
    });
});

it('mengekspor data produk ke Excel yang dikenali kembali oleh impor', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    foreach ([['=1+1', '0899001', 7], ['Gula', '0899002', 0]] as [$name, $barcode, $stock]) {
        Product::create([
            'cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'name' => $name,
            'sku' => 'S-'.$barcode, 'barcode' => $barcode, 'unit' => 'pcs', 'purchase_price' => 1000,
            'selling_price' => 1500, 'stock_quantity' => $stock, 'is_active' => true,
        ]);
    }

    $this->travelTo(now()->startOfSecond());
    Livewire::test(ListProducts::class)
        ->assertActionVisible('import_products')
        ->callAction('exportExcel')
        ->assertFileDownloaded('Data_Produk_'.now()->format('Y-m-d_His').'.xlsx');

    $path = tempnam(sys_get_temp_dir(), 'ekspor').'.xlsx';
    file_put_contents($path, Excel::raw(
        new ProductExport(Product::query()->orderBy('id')), Maatwebsite\Excel\Excel::XLSX,
    ));

    $rows = IOFactory::load($path)->getSheetByName('Produk')->toArray(null, false, false);
    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toContain('SKU', 'Barcode', 'Stok', 'Toko')
        ->and(array_slice($rows[1], 0, 3))->toBe(['S-0899001', '0899001', '=1+1'])
        ->and($rows[2][8])->toBe(0);

    // Diimpor ke toko yang sama: semuanya dikenali sebagai produk yang sudah ada.
    $analysis = $this->service->analyze($this->store, $path);
    expect($analysis['summary'])->toMatchArray(['new' => 0, 'skipped' => 2, 'error' => 0])
        ->and($analysis['rows'][0]['stock'])->toBe(7);
});

it('mengekspor satuan lain, harga grosir, dan stoknya dengan judul kolom tetap ada bila kosong', function () {
    $rows = $this->service->analyze($this->store, importWorkbookWithUnits(
        [
            ['SKU-1', '8990001', 'Mie Instan', 'Makanan', 'pcs', 3263.96, 4000, 3800, 154, 0.15, '2027-10-31', "Gurih & enak\nKemasan baru", '', 'Ya'],
            ['SKU-2', '8990002', 'Garam', '', 'bungkus', 1000, 1500, '', 0],
        ],
        [['8990001', 'Dus (40 pcs)', 'dus', 40, 150000, 145000], ['8990001', 'Pack', 'pack', 11, 42000, '']],
        [['8990001', '', 10, 3900, ''], ['8990001', 'Dus (40 pcs)', 5, 148000, 144000]],
    ))['rows'];
    $this->service->commit($this->store, $rows);
    Product::where('barcode', '8990002')->sole()->units()->create([
        'cooperative_id' => $this->cooperative->id, 'label' => 'Lama', 'unit' => 'lama', 'conversion_factor' => 5, 'selling_price' => 1, 'is_active' => false,
    ]);

    $path = tempnam(sys_get_temp_dir(), 'ekspor').'.xlsx';
    $export = function (Builder $query) use ($path): array {
        file_put_contents($path, Excel::raw(new ProductExport($query), Maatwebsite\Excel\Excel::XLSX));
        $book = IOFactory::load($path);

        return array_map(fn (string $title): array => $book->getSheetByName($title)->toArray(null, false, false), ['Produk', 'Satuan Lain', 'Harga Grosir']);
    };

    [$products, $units, $tiers] = $export(Product::query()->orderBy('id'));
    $noodle = array_combine($products[0], $products[1]);
    $salt = array_combine($products[0], $products[2]);

    expect($noodle)->toMatchArray([
        'Stok' => 154, 'Stok Satuan Lain' => '3 dus, sisa 34 pcs / 14 pack', 'Berat (kg)' => 0.15, 'Tanggal Kedaluwarsa' => '2027-10-31',
        'Deskripsi' => "Gurih & enak\nKemasan baru", 'Produk Unggulan' => 'Ya', 'Toko' => 'Toko Resmi', 'Tipe' => 'Sembako',
    ])
        ->and($salt['Stok'])->toBe(0)
        ->and((string) $salt['Stok Satuan Lain'])->toBe('')
        ->and($salt['Berat (kg)'])->toBeNull()
        ->and($units)->toHaveCount(3)
        ->and($units[1])->toEqual(['8990001', 'Mie Instan', 'Dus (40 pcs)', 'dus', 40, 150000, 145000, 3, 34])
        ->and($tiers[1])->toEqual(['8990001', 'Mie Instan', 'pcs', 10, 3900, null])
        ->and($tiers[2])->toEqual(['8990001', 'Mie Instan', 'Dus (40 pcs)', 5, 148000, 144000]);

    // Hasil ekspor lengkap bisa dipakai lagi: isinya tidak berubah setelah produknya dihapus dan diimpor ulang.
    Product::query()->get()->each->forceDelete();
    $analysis = $this->service->analyze($this->store, $path);
    expect($analysis['summary'])->toMatchArray(['new' => 2, 'error' => 0, 'units' => 2, 'tiers' => 2]);
    $this->service->commit($this->store, $analysis['rows']);
    expect($export(Product::query()->orderBy('id')))->toEqual([$products, $units, $tiers]);

    expect($export(Product::query()->whereRaw('1 = 0')))->toBe([
        [ProductExport::HEADINGS], [ProductExport::UNIT_HEADINGS], [ProductExport::TIER_HEADINGS],
    ]);
});

it('menampilkan stok dalam satuan lain di jendela Lihat produk', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $this->service->commit($this->store, $this->service->analyze($this->store, importWorkbookWithUnits(
        [['', '8990001', 'Mie Instan', '', 'pcs', 2000, 3000, '', 154], ['', '8990002', 'Garam', '', 'pcs', 1000, 1500, '', 5]],
        [['8990001', 'Dus (40 pcs)', 'dus', 40, 100000, '']],
    ))['rows']);
    $open = fn (string $barcode) => Livewire::test(ListProducts::class)
        ->mountTableAction('view', Product::where('barcode', $barcode)->sole());

    $open('8990001')->assertMountedActionModalSee(['Stok dalam Satuan Lain', 'Dus (40 pcs): 3 dus, sisa 34 pcs']);
    $open('8990002')->assertMountedActionModalSee('Stok Saat Ini')->assertMountedActionModalDontSee('Stok dalam Satuan Lain');
});

it('menolak pengguna tanpa izin menambah produk', function () {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->actingAs($user);

    expect(ImportProducts::canAccess())->toBeFalse();
});
