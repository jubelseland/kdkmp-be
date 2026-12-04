<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Helpers\NumberGenerator;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Aman',
        'slug' => 'koperasi-aman',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->otherCooperative = Cooperative::create([
        'name' => 'Koperasi Lain',
        'slug' => 'koperasi-lain',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Aman',
        'slug' => 'toko-aman',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-aman', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras 1kg',
        'slug' => 'beras-1kg',
        'sku' => 'BRS1',
        'unit' => 'pcs',
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'stock_quantity' => 10,
        'is_active' => true,
    ]);

    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 10,
        'unit_cost' => 10000,
        'opened_at' => now(),
    ]);

    $this->unit = $this->product->ensureDefaultUnit();

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    openPosShift($this->user);
    $this->actingAs($this->user);
});

function posCartWithProduct(object $test): mixed
{
    return Livewire::test(Pos::class)
        ->call('addToOrder', $test->product->id)
        ->set('payment_method_id', $test->paymentMethod->id);
}

it('menyimpan transaksi dengan harga dari master produk', function () {
    posCartWithProduct($this)
        ->call('checkout', '20.000')
        ->assertHasNoErrors()
        ->assertNotNotified('Checkout dibatalkan');

    $transaction = PosTransaction::sole();

    expect((float) $transaction->total_amount)->toBe(15000.0)
        ->and((float) $transaction->change_amount)->toBe(5000.0)
        ->and($this->product->refresh()->stock_quantity)->toBe(9);
});

it('menolak perubahan isi keranjang langsung dari browser', function (string $property, int $value) {
    posCartWithProduct($this)->set($property, $value);
})->with([
    'harga' => ['order_items.0.price', 1],
    'jumlah' => ['order_items.0.quantity', -1],
    'konversi satuan' => ['order_items.0.conversion_factor', 0],
])->throws(CannotUpdateLockedPropertyException::class);

it('membatalkan checkout dan memperbarui keranjang saat harga berubah', function () {
    $component = posCartWithProduct($this);

    $this->unit->update(['selling_price' => 18000]);

    $component->call('checkout', '20.000')
        ->assertNotified('Checkout dibatalkan')
        ->assertSet('order_items.0.price', 18000.0)
        ->assertSet('grand_total', 18000.0);

    expect(PosTransaction::count())->toBe(0);

    $component->call('checkout', '20.000');

    expect((float) PosTransaction::sole()->total_amount)->toBe(18000.0);
});

it('menolak jumlah barang yang tidak valid di keranjang tersimpan', function (int $quantity) {
    $component = Livewire::test(Pos::class)->call('addToOrder', $this->product->id);
    $items = $component->get('order_items');
    $items[0]['quantity'] = $quantity;
    session()->put('orderItems', $items);

    Livewire::test(Pos::class)
        ->set('payment_method_id', $this->paymentMethod->id)
        ->call('checkout', '20.000')
        ->assertNotified('Checkout dibatalkan');

    expect(PosTransaction::count())->toBe(0)
        ->and(PosTransactionDetail::count())->toBe(0);
})->with([0, -1]);

it('membatalkan checkout saat stok sudah tidak mencukupi', function () {
    $component = posCartWithProduct($this)->call('syncLineQuantity', 0, 5);

    $this->product->update(['stock_quantity' => 3]);

    $component->call('checkout', '100.000')->assertNotified('Checkout dibatalkan');

    expect(PosTransaction::count())->toBe(0);
});

it('membatalkan checkout saat produk dinonaktifkan', function () {
    $component = posCartWithProduct($this);

    $this->product->update(['is_active' => false]);

    $component->call('checkout', '20.000')->assertNotified('Checkout dibatalkan');

    expect(PosTransaction::count())->toBe(0);
});

it('tidak menambahkan produk koperasi lain ke keranjang', function () {
    $this->product->update(['cooperative_id' => $this->otherCooperative->id]);

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->assertSet('order_items', []);
});

it('hanya menawarkan metode pembayaran milik koperasi sendiri', function () {
    PaymentMethod::create([
        'cooperative_id' => $this->otherCooperative->id,
        'name' => 'Tunai Koperasi Lain',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $methods = Livewire::test(Pos::class)->get('payment_methods');

    expect(array_column($methods, 'id'))->toBe([$this->paymentMethod->id]);
});

it('menolak metode pembayaran yang tidak tersedia', function (array $attributes) {
    $method = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer',
        'type' => 'bank_transfer',
        'is_active' => true,
        ...array_map(fn ($value) => $value === 'other' ? $this->otherCooperative->id : $value, $attributes),
    ]);

    posCartWithProduct($this)
        ->set('payment_method_id', $method->id)
        ->call('checkout', '20.000')
        ->assertHasErrors(['payment_method_id' => 'exists']);

    expect(PosTransaction::count())->toBe(0);
})->with([
    'milik koperasi lain' => [['cooperative_id' => 'other']],
    'nonaktif' => [['is_active' => false]],
]);

it('tetap mewajibkan nominal tunai walau status tunai dipalsukan', function () {
    posCartWithProduct($this)
        ->set('is_cash', false)
        ->call('checkout', '1.000')
        ->assertHasErrors('cash_received');

    expect(PosTransaction::count())->toBe(0);
});

it('memperlakukan anggota koperasi lain sebagai pembeli umum', function () {
    $outsider = Member::create([
        'cooperative_id' => $this->otherCooperative->id,
        'member_number' => 'LAIN-001',
        'full_name' => 'Anggota Lain',
        'nik' => '1234567890123456',
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);

    posCartWithProduct($this)
        ->set('member_id', $outsider->id)
        ->assertSet('member_id', null)
        ->assertSet('name', 'Umum')
        ->call('checkout', '20.000');

    expect(PosTransaction::sole()->member_id)->toBeNull();
});

it('memegang kunci nomor transaksi sampai detail penjualan tersimpan', function () {
    $lockName = "pos_txn_{$this->cooperative->id}";
    $heldWhileSaving = null;

    PosTransactionDetail::created(function () use ($lockName, &$heldWhileSaving): void {
        $heldWhileSaving = DB::selectOne('SELECT IS_USED_LOCK(?) AS holder', [$lockName])->holder !== null;
    });

    posCartWithProduct($this)->call('checkout', '20.000');

    expect($heldWhileSaving)->toBeTrue()
        ->and(DB::selectOne('SELECT IS_USED_LOCK(?) AS holder', [$lockName])->holder)->toBeNull();
});

it('memberi nomor transaksi berurutan', function () {
    posCartWithProduct($this)->call('checkout', '20.000');
    posCartWithProduct($this)->call('checkout', '20.000');

    $numbers = PosTransaction::orderBy('id')->pluck('transaction_number')->all();

    expect($numbers)->toHaveCount(2)
        ->and((int) substr($numbers[1], -4))->toBe((int) substr($numbers[0], -4) + 1)
        ->and((int) substr(NumberGenerator::generatePosTransactionNumber($this->cooperative->id), -4))
        ->toBe((int) substr($numbers[1], -4) + 1);
});
