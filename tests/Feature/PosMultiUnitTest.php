<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush(); // clear session pollution between tests

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Multi Satuan',
        'slug' => 'koperasi-multi-satuan',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Utama',
        'slug' => 'toko-utama',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate([
        'name' => PosPage::SHIELD_PERMISSION,
        'guard_name' => 'web',
    ]);
    $kasirRole = Role::findOrCreate('kasir-multi-unit', 'web');
    $kasirRole->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->user, [$kasirRole->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Air Mineral 600ml',
        'slug' => 'air-mineral-600ml',
        'sku' => 'AM600',
        'unit' => 'pcs',
        'purchase_price' => 2000,
        'selling_price' => 4000,
        'stock_quantity' => 48,
        'is_active' => true,
    ]);

    // Buat lapisan FIFO untuk 48 pcs
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 48,
        'unit_cost' => 2000,
        'opened_at' => now(),
    ]);

    // Unit pcs
    $this->unitPcs = ProductUnit::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Pcs',
        'unit' => 'pcs',
        'conversion_factor' => 1,
        'selling_price' => 4000,
        'is_default' => true,
        'is_active' => true,
        'sort_order' => 0,
    ]);

    // Unit dus = 24 pcs
    $this->unitDus = ProductUnit::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Dus (24 Pcs)',
        'unit' => 'dus',
        'conversion_factor' => 24,
        'selling_price' => 84000,
        'is_default' => false,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'code' => 'CASH',
        'type' => 'cash',
        'is_active' => true,
    ]);

    openPosShift($this->user);
});

it('menampilkan tombol satuan di grid produk POS jika produk punya multi satuan', function () {
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->assertSee('Pcs')
        ->assertSee('Dus (24 Pcs)');
});

it('menambah produk legacy tanpa product_units ke keranjang via auto-backfill', function () {
    $this->unitPcs->delete();
    $this->unitDus->delete();

    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id);

    $orderItems = $component->get('order_items');
    expect($orderItems)->toHaveCount(1);
    expect($orderItems[0]['quantity'])->toBe(1);
    expect($orderItems[0]['price'])->toBe(4000.0);
    expect($orderItems[0]['conversion_factor'])->toBe(1);

    $this->assertDatabaseHas('product_units', [
        'product_id' => $this->product->id,
        'is_default' => true,
        'is_active' => true,
        'conversion_factor' => 1,
    ]);
});

it('menambah item ke keranjang dengan satuan pcs (conversion_factor=1)', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitPcs->id);

    $orderItems = $component->get('order_items');
    expect($orderItems)->toHaveCount(1);
    expect($orderItems[0]['product_unit_id'])->toBe($this->unitPcs->id);
    expect($orderItems[0]['conversion_factor'])->toBe(1);
    expect($orderItems[0]['price'])->toBe(4000.0);
});

it('menambah item ke keranjang dengan satuan dus (conversion_factor=24)', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitDus->id);

    $orderItems = $component->get('order_items');
    expect($orderItems)->toHaveCount(1);
    expect($orderItems[0]['product_unit_id'])->toBe($this->unitDus->id);
    expect($orderItems[0]['unit_label'])->toBe('Dus (24 Pcs)');
    expect($orderItems[0]['conversion_factor'])->toBe(24);
    expect($orderItems[0]['price'])->toBe(84000.0);
});

it('produk pcs dan dus muncul sebagai 2 item terpisah di keranjang', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitPcs->id)
        ->call('addToOrder', $this->product->id, $this->unitDus->id);

    expect($component->get('order_items'))->toHaveCount(2);
});

it('checkout POS mengurangi stok base unit dengan benar untuk satuan dus', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitDus->id);

    // Pastikan item masuk ke cart
    $orderItems = $component->get('order_items');
    expect($orderItems)->not->toBeEmpty('order_items harus berisi 1 item setelah addToOrder');
    expect($orderItems[0]['conversion_factor'])->toBe(24);

    $component
        ->set('payment_method_id', $this->paymentMethod->id)
        ->set('cash_received', '84000');

    $component->call('checkout');

    // Pastikan tidak ada notifikasi error
    $component->assertNotNotified('Checkout gagal');

    // 1 dus = 24 pcs base unit → stok harus berkurang 24
    $this->product->refresh();
    expect($this->product->stock_quantity)->toBe(24);

    // FIFO layer harus tersisa 48 - 24 = 24
    $layerTotal = ProductStockLayer::where('product_id', $this->product->id)->sum('quantity_remaining');
    expect((int) $layerTotal)->toBe(24);
});

it('checkout POS: HPP dan profit per unit transaksi (dus) benar', function () {
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitDus->id)
        ->set('payment_method_id', $this->paymentMethod->id)
        ->set('cash_received', '84000')
        ->call('checkout');

    $detail = PosTransactionDetail::query()
        ->where('product_unit_id', $this->unitDus->id)
        ->latest('id')
        ->first();

    expect($detail)->not->toBeNull()
        ->and((int) $detail->conversion_factor)->toBe(24)
        ->and((float) $detail->cost_price)->toBe(48_000.0)
        ->and((float) $detail->profit)->toBe(36_000.0);
});

it('checkout POS: PosTransactionDetail menyimpan snapshot unit dengan benar', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitDus->id)
        ->set('payment_method_id', $this->paymentMethod->id)
        ->set('cash_received', '84000');

    $component->call('checkout');

    $this->assertDatabaseHas('pos_transaction_details', [
        'product_unit_id' => $this->unitDus->id,
        'unit_label' => 'Dus (24 Pcs)',
        'conversion_factor' => 24,
        'quantity' => 1,
        'unit_price' => 84000,
    ]);
});

it('tier harga grosir berlaku di POS saat qty memenuhi min_quantity', function () {
    // Tambah tier: beli 2 dus harga 80000
    ProductUnitTier::create([
        'product_unit_id' => $this->unitDus->id,
        'min_quantity' => 2,
        'price' => 80000,
        'member_price' => null,
    ]);

    $this->actingAs($this->user);

    // Tambah 1 dus dulu
    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitDus->id);

    // qty=1, tier belum berlaku → harga 84000
    expect($component->get('order_items')[0]['price'])->toBe(84000.0);

    // Tambah lagi (total qty=2), tier berlaku → harga 80000
    $component->call('increaseQuantity', $this->product->id);

    $orderItems = $component->get('order_items');
    expect($orderItems[0]['price'])->toBe(80000.0);
});

it('syncLineDiscount menerapkan diskon per item dengan format ribuan', function () {
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitPcs->id)
        ->call('syncLineDiscount', 0, '1.000')
        ->assertSet('order_items.0.discount_per_item', 1000.0);
});

it('syncTransactionDiscount menerapkan diskon nominal dengan format ribuan', function () {
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitPcs->id)
        ->call('syncTransactionDiscount', '', '1.000')
        ->assertSet('applied_discount_amount', 1000.0)
        ->assertSet('grand_total', 3000.0);
});

it('syncCashReceived menghitung kembalian dari nominal berformat ribuan', function () {
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->set('is_cash', true)
        ->set('grand_total', 15000)
        ->call('syncCashReceived', '20.000')
        ->assertSet('cash_received', '20.000')
        ->assertSet('change', 5000.0);
});

it('tier harga grosir kembali ke harga normal saat qty turun di bawah min_quantity', function () {
    ProductUnitTier::create([
        'product_unit_id' => $this->unitDus->id,
        'min_quantity' => 2,
        'price' => 80000,
        'member_price' => null,
    ]);

    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id, $this->unitDus->id)
        ->call('increaseQuantity', $this->product->id);

    expect($component->get('order_items')[0]['price'])->toBe(80000.0);

    $component->call('decreaseQuantity', $this->product->id);

    expect($component->get('order_items')[0]['quantity'])->toBe(1)
        ->and($component->get('order_items')[0]['price'])->toBe(84000.0);
});

it('ketik atau scan barcode memakai satuan default tanpa membuka modal picker', function () {
    $this->product->update(['barcode' => '8991234567890']);
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('submitSearch', '8991234567890');

    expect($component->get('pendingUnitProductId'))->toBeNull();

    $orderItems = $component->get('order_items');
    expect($orderItems)->toHaveCount(1)
        ->and($orderItems[0]['product_unit_id'])->toBe($this->unitPcs->id);

    $component->call('submitSearch', '8991234567890');
    expect($component->get('pendingUnitProductId'))->toBeNull();
    expect($component->get('order_items'))->toHaveCount(1)
        ->and($component->get('order_items')[0]['quantity'])->toBe(2);
});

it('enter pada kolom cari menambah barang dari SKU atau satu-satunya hasil nama', function (string $term) {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->set('search', $term)
        ->call('submitSearch', $term)
        ->assertReturned(true)
        ->assertSet('search', '');

    expect($component->get('order_items'))->toHaveCount(1)
        ->and($component->get('order_items')[0]['product_id'])->toBe($this->product->id);
})->with(['AM600', 'am600', 'mineral']);

it('enter dengan hasil lebih dari satu hanya menyaring daftar produk', function () {
    $this->actingAs($this->user);
    Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Air Mineral 1500ml',
        'slug' => 'air-mineral-1500ml',
        'sku' => 'AM1500',
        'unit' => 'pcs',
        'purchase_price' => 4000,
        'selling_price' => 7000,
        'stock_quantity' => 10,
        'is_active' => true,
    ]);

    $component = Livewire::test(Pos::class)
        ->call('submitSearch', 'Air Mineral')
        ->assertReturned(false)
        ->assertSet('search', 'Air Mineral')
        ->assertSee('Air Mineral 1500ml');

    expect($component->get('order_items'))->toBeEmpty();
});

it('enter dengan kata yang tidak ada memberi tahu dan tidak mengubah keranjang', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Pos::class)
        ->call('submitSearch', 'tidak-ada-barang-ini')
        ->assertReturned(false)
        ->assertNotified('Produk tidak ditemukan: tidak-ada-barang-ini');

    expect($component->get('order_items'))->toBeEmpty();
});

it('halaman kasir terbuka lengkap dengan bar atas dan menu pengguna', function () {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));

    $this->withoutVite()
        ->get(PosPage::getUrl(panel: 'koperasi', tenant: $this->cooperative))
        ->assertOk()
        ->assertSee('POS Kasir')
        ->assertDontSee('app-pos-integration', escape: false)
        ->assertSee('Printer terputus')
        ->assertSee('fi-user-menu-trigger', escape: false)
        ->assertSee('id="pos-search"', escape: false);
});

it('pencarian tanpa hasil menampilkan empty state dengan tombol tampilkan semua produk', function () {
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->set('search', 'tidak-ada-barang-ini')
        ->assertSee('Produk tidak ditemukan')
        ->assertSee('Tampilkan semua produk')
        ->assertDontSee('Belum ada produk untuk dijual')
        ->call('resetProductFilters')
        ->assertSet('search', '')
        ->assertSet('selectedCategory', null)
        ->assertDontSee('Produk tidak ditemukan')
        ->assertSee($this->product->name);
});

it('koperasi tanpa stok menampilkan empty state katalog kosong', function () {
    $this->product->update(['stock_quantity' => 0]);
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->assertSee('Belum ada produk untuk dijual')
        ->assertDontSee('Tampilkan semua produk');
});

it('daftar anggota di kasir membawa nomor telepon untuk dicari', function () {
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Ari Wibowo',
        'member_number' => 'AG-001',
        'membership_status' => 'active',
        'phone' => '6281200000001',
    ]);
    $this->actingAs($this->user);

    Livewire::test(Pos::class)
        ->assertDontSee('6281200000001')
        ->call('searchMembers', '6281200000001')
        ->assertReturned([[
            'id' => $member->id,
            'name' => 'Ari Wibowo',
            'number' => 'AG-001',
            'phone' => '6281200000001',
        ]]);
});
