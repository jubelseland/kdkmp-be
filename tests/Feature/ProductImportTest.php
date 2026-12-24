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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

describe('halaman impor', function () {
    beforeEach(function () {
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->ops()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->cooperative, isQuiet: true);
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

        // Isi templat (dua contoh baris) lolos pemeriksaan impor apa adanya.
        $path = tempnam(sys_get_temp_dir(), 'templat').'.xlsx';
        file_put_contents($path, Excel::raw(new ProductImportTemplateExport, Maatwebsite\Excel\Excel::XLSX));

        $analysis = $this->service->analyze($this->store, $path);

        expect($analysis['summary'])->toMatchArray(['new' => 2, 'error' => 0, 'skipped' => 0]);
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

    $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);
    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toContain('SKU', 'Barcode', 'Stok', 'Toko')
        ->and(array_slice($rows[1], 0, 3))->toBe(['S-0899001', '0899001', '=1+1'])
        ->and((int) $rows[2][8])->toBe(0);

    // Diimpor ke toko yang sama: semuanya dikenali sebagai produk yang sudah ada.
    $analysis = $this->service->analyze($this->store, $path);
    expect($analysis['summary'])->toMatchArray(['new' => 0, 'skipped' => 2, 'error' => 0])
        ->and($analysis['rows'][0]['stock'])->toBe(7);
});

it('menolak pengguna tanpa izin menambah produk', function () {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->actingAs($user);

    expect(ImportProducts::canAccess())->toBeFalse();
});
