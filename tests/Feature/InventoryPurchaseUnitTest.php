<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Inventories\Pages\CreateInventory;
use App\Filament\Resources\Inventories\Pages\ViewInventory;
use App\Filament\Resources\Inventories\Schemas\InventoryForm;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Satuan Beli',
        'slug' => 'koperasi-satuan-beli',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Satuan',
        'slug' => 'toko-satuan',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);
    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Mie Instan',
        'sku' => 'MIE',
        'unit' => 'pcs',
        'purchase_price' => 2000,
        'selling_price' => 3000,
        'stock_quantity' => 0,
        'is_active' => true,
    ]);
    $this->dus = ProductUnit::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Dus (24 pcs)',
        'unit' => 'dus',
        'conversion_factor' => 24,
        'selling_price' => 70000,
        'is_active' => true,
    ]);

    $codes = (new ReflectionMethod(AutoJournalService::class, 'getAccountCodesForStoreType'))->invoke(null, 'grocery');
    foreach (['1101', '5401', $codes['persediaan'], $codes['hpp']] as $code) {
        ChartOfAccount::firstOrCreate(['code' => $code], ['name' => "Akun {$code}", 'type' => 'asset', 'is_active' => true]);
    }
});

function purchaseDocument(array $lines): Inventory
{
    $inventory = Inventory::create([
        'cooperative_id' => test()->cooperative->id,
        'store_id' => test()->store->id,
        'type' => 'in',
        'source' => 'pembelian',
        'payment_method_type' => 'cash',
        'purchased_at' => now()->toDateString(),
        'total' => 0,
    ]);

    foreach ($lines as $line) {
        InventoryItem::create(['inventory_id' => $inventory->id, 'stock' => 0] + $line);
    }

    return $inventory;
}

function layerValue(Product $product): float
{
    return round(ProductStockLayer::query()->where('product_id', $product->id)->get()
        ->sum(fn (ProductStockLayer $layer): float => $layer->quantity_remaining * (float) $layer->unit_cost), 2);
}

it('menerima 5 dus isi 24 seharga Rp48.000: stok 120 pcs, harga pokok Rp2.000, jurnal Rp240.000', function () {
    purchaseDocument([[
        'product_id' => $this->product->id,
        'product_unit_id' => $this->dus->id,
        'unit_quantity' => 5,
        'unit_cost_price' => 48000,
    ]]);

    $item = InventoryItem::query()->sole();
    expect($this->product->fresh()->stock_quantity)->toBe(120)
        ->and($item->quantity)->toBe(120)
        ->and((float) $item->cost_price)->toBe(2000.0)
        ->and((float) $item->line_total)->toBe(240000.0)
        ->and($item->unit_label)->toBe('Dus (24 pcs)')
        ->and($item->unit_conversion_factor)->toBe(24)
        ->and(layerValue($this->product))->toBe(240000.0)
        ->and(JournalEntry::query()->sole()->total_debit)->toBe(240000.0);

    $movement = StockMovement::query()->where('type', 'in')->sole();
    expect($movement->quantity_change)->toBe(120)->and($movement->balance_after)->toBe(120);
});

it('menjaga jurnal dan lapisan FIFO tetap sama saat harga tidak habis dibagi', function () {
    purchaseDocument([[
        'product_id' => $this->product->id,
        'product_unit_id' => $this->dus->id,
        'unit_quantity' => 1,
        'unit_cost_price' => 50000,
    ]]);

    expect($this->product->fresh()->stock_quantity)->toBe(24)
        ->and(ProductStockLayer::query()->where('product_id', $this->product->id)->sum('quantity_remaining'))->toEqual(24)
        ->and(layerValue($this->product))->toBe(50000.0)
        ->and(JournalEntry::query()->sole()->total_debit)->toBe(50000.0)
        ->and(InventoryItem::query()->sole()->lineTotal())->toBe(50000.0);
});

it('memakai satuan dasar bila satuan tidak dipilih', function () {
    purchaseDocument([[
        'product_id' => $this->product->id,
        'unit_quantity' => 10,
        'unit_cost_price' => 2000,
    ]]);

    $item = InventoryItem::query()->sole();
    expect($this->product->fresh()->stock_quantity)->toBe(10)
        ->and($item->unit_label)->toBe('pcs')
        ->and($item->unit_conversion_factor)->toBe(1)
        ->and(JournalEntry::query()->sole()->total_debit)->toBe(20000.0);
});

it('menyimpan satuan dan isinya saat itu sehingga perubahan isi per dus tidak mengubah catatan lama', function () {
    purchaseDocument([[
        'product_id' => $this->product->id,
        'product_unit_id' => $this->dus->id,
        'unit_quantity' => 2,
        'unit_cost_price' => 48000,
    ]]);

    $this->dus->update(['conversion_factor' => 12]);

    $item = InventoryItem::query()->sole();
    expect($item->quantity)->toBe(48)->and($item->unit_conversion_factor)->toBe(24);

    // Koreksi jumlah tetap memakai isi yang tersimpan di catatan.
    $item->update(['unit_quantity' => 3]);

    expect($item->fresh()->quantity)->toBe(72)
        ->and($this->product->fresh()->stock_quantity)->toBe(72)
        ->and(layerValue($this->product))->toBe(144000.0);
});

it('menjurnal semua baris satuan beli dalam satu jurnal', function () {
    $second = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras',
        'sku' => 'BRS',
        'unit' => 'kg',
        'purchase_price' => 12000,
        'selling_price' => 15000,
        'stock_quantity' => 0,
        'is_active' => true,
    ]);
    $karung = ProductUnit::create([
        'product_id' => $second->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Karung (25 kg)',
        'unit' => 'karung',
        'conversion_factor' => 25,
        'selling_price' => 320000,
        'is_active' => true,
    ]);

    $inventory = purchaseDocument([
        ['product_id' => $this->product->id, 'product_unit_id' => $this->dus->id, 'unit_quantity' => 5, 'unit_cost_price' => 48000],
        ['product_id' => $second->id, 'product_unit_id' => $karung->id, 'unit_quantity' => 2, 'unit_cost_price' => 300000],
    ]);

    $journal = JournalEntry::query()->sole();
    expect($journal->total_debit)->toBe(840000.0)
        ->and($journal->total_credit)->toBe(840000.0)
        ->and((float) $inventory->fresh()->total)->toBe(840000.0)
        ->and($second->fresh()->stock_quantity)->toBe(50);
});

it('menolak satuan milik produk lain', function () {
    $other = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Teh',
        'sku' => 'TEH',
        'unit' => 'pcs',
        'purchase_price' => 1000,
        'selling_price' => 2000,
        'stock_quantity' => 0,
        'is_active' => true,
    ]);

    expect(fn () => purchaseDocument([[
        'product_id' => $other->id,
        'product_unit_id' => $this->dus->id,
        'unit_quantity' => 1,
        'unit_cost_price' => 1000,
    ]]))->toThrow(InvalidArgumentException::class);
});

it('menghapus kedua lapisan dan mengembalikan stok saat baris dihapus', function () {
    purchaseDocument([[
        'product_id' => $this->product->id,
        'product_unit_id' => $this->dus->id,
        'unit_quantity' => 1,
        'unit_cost_price' => 50000,
    ]]);

    InventoryItem::query()->sole()->delete();

    expect($this->product->fresh()->stock_quantity)->toBe(0)
        ->and(ProductStockLayer::query()->where('product_id', $this->product->id)->count())->toBe(0);
});

it('tetap menampilkan dan menjurnal catatan barang masuk lama tanpa satuan', function () {
    purchaseDocument([[
        'product_id' => $this->product->id,
        'cost_price' => 2500,
        'quantity' => 10,
    ]]);

    $item = InventoryItem::query()->sole();
    expect($item->line_total)->toBeNull()
        ->and($item->unit_quantity)->toBeNull()
        ->and($item->lineTotal())->toBe(25000.0)
        ->and($this->product->fresh()->stock_quantity)->toBe(10)
        ->and(layerValue($this->product))->toBe(25000.0)
        ->and(JournalEntry::query()->sole()->total_debit)->toBe(25000.0);
});

it('menampilkan hasil konversi sebelum disimpan', function () {
    expect(InventoryForm::conversionPreview($this->product->id, $this->dus->id, 5, 48000))
        ->toBe('5 Dus (24 pcs) × 24 = 120 pcs · harga pokok Rp2.000/pcs · total Rp240.000')
        ->and(InventoryForm::conversionPreview($this->product->id, null, 0, 0))
        ->toBe('Isi jumlah dan harga beli untuk melihat hasil konversi.');
});

it('menyimpan barang masuk satuan beli lewat form', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    Livewire::test(CreateInventory::class)
        ->fillForm([
            'store_id' => $this->store->id,
            'type' => 'in',
            'source' => 'purchase',
            'payment_method_type' => 'cash',
            'purchased_at' => now()->toDateString(),
            'inventoryItems' => [
                ['product_id' => $this->product->id, 'product_unit_id' => $this->dus->id, 'unit_quantity' => 5, 'unit_cost_price' => 48000, 'stock' => 0],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $item = InventoryItem::query()->sole();
    expect($this->product->fresh()->stock_quantity)->toBe(120)
        ->and((float) $item->line_total)->toBe(240000.0)
        ->and(JournalEntry::query()->sole()->total_debit)->toBe(240000.0);
});

it('meminta keterangan untuk sumber Lainnya dan mengisi tanggal hari ini sekali klik', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $page = Livewire::test(CreateInventory::class)
        ->fillForm(['store_id' => $this->store->id, 'type' => 'in', 'source' => 'purchase'])
        ->assertFormFieldHidden('source_note')
        ->callAction(TestAction::make('purchased_today')->schemaComponent('purchased_at'))
        ->fillForm([
            'source' => 'other',
            'payment_method_type' => 'cash',
            'inventoryItems' => [
                ['product_id' => $this->product->id, 'unit_quantity' => 2, 'unit_cost_price' => 1000, 'stock' => 0],
            ],
        ])
        ->assertFormFieldVisible('source_note')
        ->call('create')
        ->assertHasFormErrors(['source_note' => 'required']);

    $page->fillForm(['source_note' => 'Pasar induk'])->call('create')->assertHasNoFormErrors();

    $inventory = Inventory::query()->sole();
    expect($inventory->source)->toBe('other')
        ->and($inventory->source_label)->toBe('Lainnya: Pasar induk')
        ->and($inventory->purchased_at->toDateString())->toBe(now()->toDateString())
        ->and(JournalEntry::query()->sole()->description)->toContain('Lainnya: Pasar induk');

    $inventory->update(['source' => 'purchase']);
    expect($inventory->fresh()->source_note)->toBeNull();
});

it('menampilkan dokumen stok dalam mode lihat dengan isi satuan saat dicatat', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $inventory = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'in', 'source' => 'other', 'source_note' => 'Pasar induk', 'payment_method_type' => 'cash', 'purchased_at' => now(), 'total' => 240000]);
    InventoryItem::create(['inventory_id' => $inventory->id, 'product_id' => $this->product->id, 'product_unit_id' => $this->dus->id, 'unit_quantity' => 5, 'unit_cost_price' => 48000, 'stock' => 0]);
    $this->dus->update(['conversion_factor' => 12]);

    Livewire::test(ViewInventory::class, ['record' => $inventory->id])
        ->assertOk()
        ->assertSee(['Lainnya: Pasar induk', $this->product->name, '× 24 = 120', 'Rp 2.000', 'Rp 240.000']);
});

it('langsung memakai toko bila hanya satu, dan meminta memilih bila ada dua', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $store = fn (int $cooperativeId, string $slug, bool $active) => Store::create([
        'cooperative_id' => $cooperativeId, 'name' => $slug, 'slug' => $slug, 'store_type' => 'grocery', 'is_official' => true, 'is_active' => $active,
    ]);

    // Toko nonaktif dan toko koperasi lain tidak dihitung.
    $store($this->cooperative->id, 'toko-nonaktif', false);
    $store($this->cooperative->id + 1000, 'toko-koperasi-lain', true);
    Livewire::test(CreateInventory::class)->assertFormSet(['store_id' => $this->store->id]);

    $store($this->cooperative->id, 'toko-kedua', true);
    Livewire::test(CreateInventory::class)
        ->assertFormSet(['store_id' => null])
        ->call('create')
        ->assertHasFormErrors(['store_id' => 'required']);
});
