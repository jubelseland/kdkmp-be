<?php

use App\Enums\CooperativeType;
use App\Exceptions\StockDocumentException;
use App\Filament\Resources\Inventories\Pages\CreateInventory;
use App\Filament\Resources\Inventories\Pages\EditInventory;
use App\Filament\Resources\Products\Pages\StockCard;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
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
    foreach (['1101', '2115', '5401', $codes['persediaan'], $codes['hpp']] as $code) {
        ChartOfAccount::firstOrCreate(['code' => $code], ['name' => "Akun {$code}", 'type' => 'asset', 'is_active' => true]);
    }
});

beforeEach(function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $this->form = fn (string $type, array $item) => Livewire::test(CreateInventory::class)->fillForm([
        'store_id' => $this->store->id,
        'type' => $type,
        'source' => ['in' => 'purchase', 'out' => 'damaged', 'adjustment' => 'opname'][$type],
        ...($type === 'in' ? ['payment_method_type' => 'cash', 'purchased_at' => now()->subDays(3)->toDateString()] : []),
        'inventoryItems' => [['product_id' => $this->product->id, 'stock' => 0, ...$item]],
    ]);
    $this->receive = function (int $quantity, int $price): Inventory {
        ($this->form)('in', ['unit_quantity' => $quantity, 'unit_cost_price' => $price])->call('create')->assertHasNoFormErrors();

        return Inventory::query()->latest('id')->first();
    };
    $this->edit = function (Inventory $inventory, array $changes) {
        $page = Livewire::test(EditInventory::class, ['record' => $inventory->id]);
        $key = array_key_first($page->get('data.inventoryItems'));
        foreach ($changes as $field => $value) {
            $page->set("data.inventoryItems.{$key}.{$field}", $value);
        }

        return $page->call('save');
    };
    // Stok produk, sisa di kartu stok, jumlah lapisan FIFO, dan nilai lapisan FIFO.
    $this->state = function (): array {
        $layers = ProductStockLayer::query()->where('product_id', $this->product->id)->get();

        return [
            (int) $this->product->fresh()->stock_quantity,
            (int) StockMovement::query()->where('product_id', $this->product->id)->latest('id')->value('balance_after'),
            (int) $layers->sum('quantity_remaining'),
            (float) $layers->sum(fn (ProductStockLayer $layer): float => $layer->quantity_remaining * (float) $layer->unit_cost),
        ];
    };
    $this->latestJournal = fn (): float => (float) JournalEntry::query()->whereNull('reversal_of_id')->latest('id')->first()->total_debit;
});

it('menyamakan harga modal dengan jurnal saat harga atau jumlah barang masuk dikoreksi', function () {
    $inventory = ($this->receive)(10, 1000);

    ($this->edit)($inventory, ['unit_cost_price' => 2000])->assertHasNoFormErrors();
    expect(($this->state)())->toBe([10, 10, 10, 20000.0])->and(($this->latestJournal)())->toBe(20000.0);

    ($this->edit)($inventory, ['unit_quantity' => 8, 'unit_cost_price' => 1500])->assertHasNoFormErrors();
    expect(($this->state)())->toBe([8, 8, 8, 12000.0])->and(($this->latestJournal)())->toBe(12000.0);
});

it('menolak ubah harga atau hapus baris bila sebagian barangnya sudah keluar', function () {
    $inventory = ($this->receive)(10, 1000);
    ($this->receive)(20, 1000);
    ($this->form)('out', ['quantity' => 3])->call('create')->assertHasNoFormErrors();
    $before = ($this->state)();
    $journals = JournalEntry::query()->count();

    ($this->edit)($inventory, ['unit_cost_price' => 2000])->assertNotified('Dokumen stok belum disimpan');

    $page = Livewire::test(EditInventory::class, ['record' => $inventory->id]);
    $page->set('data.inventoryItems', [])->call('save')->assertNotified('Dokumen stok belum disimpan');

    expect(($this->state)())->toBe($before)
        ->and($inventory->inventoryItems()->count())->toBe(1)
        ->and(JournalEntry::query()->count())->toBe($journals);
});

it('menjurnal penyesuaian dari stok sebenarnya walau stok di form sudah usang', function () {
    ($this->receive)(10, 1000);
    $page = ($this->form)('adjustment', ['quantity' => 7, 'cost_price' => 1000, 'stock' => 10]);
    ($this->form)('out', ['quantity' => 2])->call('create')->assertHasNoFormErrors();

    $page->call('create')->assertHasNoFormErrors();
    expect(($this->state)())->toBe([7, 7, 7, 7000.0])->and(($this->latestJournal)())->toBe(1000.0);

    ($this->edit)(Inventory::query()->latest('id')->first(), ['quantity' => 5])->assertNotified('Dokumen stok belum disimpan');
    expect(($this->state)())->toBe([7, 7, 7, 7000.0]);
});

it('menolak barang keluar melebihi stok dengan pesan, lalu bisa diperbaiki dan disimpan', function () {
    ($this->receive)(5, 1000);

    $page = ($this->form)('out', ['quantity' => 8])->call('create')->assertNotified('Dokumen stok belum disimpan');
    expect(Inventory::query()->count())->toBe(1)->and(($this->state)())->toBe([5, 5, 5, 5000.0]);

    $key = array_key_first($page->get('data.inventoryItems'));
    $page->set("data.inventoryItems.{$key}.quantity", 4)->call('create')->assertHasNoFormErrors()->assertRedirect();
    expect(Inventory::query()->count())->toBe(2)->and(($this->state)())->toBe([1, 1, 1, 1000.0]);
});

it('tidak mengubah stok saat jurnal dokumennya sudah diposting', function () {
    $inventory = ($this->receive)(10, 1000);
    JournalEntry::query()->update(['status' => 'posted']);

    ($this->edit)($inventory, ['unit_quantity' => 15])->assertNotified('Tidak Dapat Diedit');

    expect(($this->state)())->toBe([10, 10, 10, 10000.0])
        ->and((int) $inventory->inventoryItems()->sole()->quantity)->toBe(10);
});

it('menolak mengganti produk pada baris yang sudah disimpan', function () {
    $inventory = ($this->receive)(10, 1000);
    $other = Product::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'name' => 'Lain', 'sku' => 'LAIN', 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 0, 'is_active' => true]);

    expect(fn () => $inventory->inventoryItems()->sole()->update(['product_id' => $other->id]))->toThrow(StockDocumentException::class);
});

it('mengunci baris produk saat stok diubah', function () {
    DB::enableQueryLog();
    ($this->receive)(1, 1000);

    expect(collect(DB::getQueryLog())->pluck('query')->contains(fn (string $sql): bool => str_contains($sql, '`products`') && str_ends_with($sql, 'for update')))->toBeTrue();
});

it('menampilkan tanggal beli di kartu stok hanya untuk barang masuk', function () {
    ($this->receive)(10, 1000);
    ($this->form)('out', ['quantity' => 1])->call('create');
    $date = now()->subDays(3)->format('d/m/Y');

    expect(StockMovement::query()->with('reference')->orderBy('id')->get()->map->purchaseDate()->all())->toBe([$date, null]);
    Livewire::test(StockCard::class, ['record' => $this->product->id])->loadTable()->assertSee("Tgl beli {$date}");
});

it('mengunci harga dan baris di form hanya setelah sebagian barangnya keluar', function () {
    $inventory = ($this->receive)(10, 1000);
    $lock = function () use ($inventory): array {
        $page = Livewire::test(EditInventory::class, ['record' => $inventory->id]);
        $row = 'inventoryItems.'.array_key_first($page->get('data.inventoryItems'));
        $repeater = $page->instance()->form->getComponent('inventoryItems');
        $delete = $repeater->getAction('delete');

        return [
            $page->instance()->form->getComponent("{$row}.product_id")->isDisabled(),
            $page->instance()->form->getComponent("{$row}.unit_cost_price")->isDisabled(),
            $delete(['item' => str($row)->after('.')->toString()])->isHidden(),
        ];
    };

    expect($lock())->toBe([true, false, false]);
    ($this->form)('out', ['quantity' => 3])->call('create')->assertHasNoFormErrors();
    expect($lock())->toBe([true, true, true]);

    // Jumlah masih boleh ditambah; harga yang terkunci tidak berubah.
    ($this->edit)($inventory, ['unit_quantity' => 12])->assertHasNoFormErrors()->assertNotNotified('Dokumen stok belum disimpan');
    expect(($this->state)())->toBe([9, 9, 9, 9000.0])
        ->and((float) $inventory->inventoryItems()->sole()->unit_cost_price)->toBe(1000.0);
});

it('menolak pengurangan jumlah bila sebagian barangnya sudah keluar', function (int $quantity) {
    $inventory = ($this->receive)(10, 1000);
    ($this->receive)(20, 2000);
    ($this->form)('out', ['quantity' => 3])->call('create')->assertHasNoFormErrors();
    $before = ($this->state)();
    $journals = JournalEntry::query()->count();

    ($this->edit)($inventory, ['unit_quantity' => $quantity])->assertNotified('Dokumen stok belum disimpan');

    expect(($this->state)())->toBe($before)
        ->and((int) $inventory->inventoryItems()->sole()->quantity)->toBe(10)
        ->and(JournalEntry::query()->count())->toBe($journals);
})->with([8, 2]);

// Nilai bersih (debit - kredit) seluruh jurnal dokumen per kode akun, termasuk jurnal pembalik.
function journalNet(Inventory $inventory): array
{
    return JournalEntryDetail::query()
        ->whereHas('journalEntry', fn ($query) => $query->where('reference_type', Inventory::class)->where('reference_id', $inventory->id))
        ->with('chartOfAccount')->get()
        ->groupBy(fn (JournalEntryDetail $detail): string => $detail->chartOfAccount->code)
        ->map(fn ($details): float => round((float) $details->sum('debit_amount') - (float) $details->sum('credit_amount'), 2))
        ->filter(fn (float $net): bool => $net !== 0.0)
        ->sortKeys()->all();
}

it('tetap punya satu nilai jurnal yang berlaku setelah dikoreksi berkali-kali', function () {
    $inventory = ($this->receive)(10, 1000);

    foreach ([2000, 1500, 1200] as $price) {
        ($this->edit)($inventory, ['unit_cost_price' => $price])->assertHasNoFormErrors();
    }

    expect(journalNet($inventory))->toBe([1101 => -12000.0, 1111 => 12000.0]);
});

it('memperbarui jurnal saat metode pembayaran atau tanggal pembelian dikoreksi', function () {
    $inventory = ($this->receive)(10, 1000);
    $page = fn () => Livewire::test(EditInventory::class, ['record' => $inventory->id]);

    $page()->set('data.payment_method_type', 'utang')->call('save')->assertHasNoFormErrors();
    expect(journalNet($inventory))->toBe([1111 => 10000.0, 2115 => -10000.0]);

    $date = now()->subDays(10)->toDateString();
    $page()->set('data.purchased_at', $date)->call('save')->assertHasNoFormErrors();
    $journal = JournalEntry::query()->where('reference_id', $inventory->id)->whereNull('reversal_of_id')->latest('id')->first();

    expect($journal->journal_date->toDateString())->toBe($date)
        ->and(journalNet($inventory))->toBe([1111 => 10000.0, 2115 => -10000.0]);
});

it('menolak menghapus baris penyesuaian yang sudah disimpan', function () {
    ($this->receive)(10, 1000);
    ($this->form)('adjustment', ['quantity' => 7, 'cost_price' => 1000])->call('create')->assertHasNoFormErrors();
    $inventory = Inventory::query()->latest('id')->first();
    $before = ($this->state)();

    Livewire::test(EditInventory::class, ['record' => $inventory->id])
        ->set('data.inventoryItems', [])->call('save')->assertNotified('Dokumen stok belum disimpan');

    expect(($this->state)())->toBe($before)->and($inventory->inventoryItems()->count())->toBe(1);
});
