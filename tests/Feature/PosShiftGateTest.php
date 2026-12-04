<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\PosShiftService;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Gerbang Shift',
        'slug' => 'koperasi-gerbang-shift',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Gerbang',
        'slug' => 'toko-gerbang',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-gerbang', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $store->id,
        'name' => 'Minyak 1L',
        'slug' => 'minyak-1l',
        'sku' => 'MYK1',
        'unit' => 'pcs',
        'purchase_price' => 30000,
        'selling_price' => 37500,
        'stock_quantity' => 20,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 20,
        'unit_cost' => 30000,
        'opened_at' => now(),
    ]);
    $this->product->ensureDefaultUnit();

    // Non-tunai dibuat lebih dulu: default harus memilih tunai, bukan sekadar yang pertama.
    $this->transfer = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer',
        'type' => 'bank_transfer',
        'is_active' => true,
    ]);
    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->actingAs($this->user);
});

it('menampilkan form buka shift dan menyembunyikan katalog saat belum ada shift', function () {
    Livewire::test(Pos::class)
        ->assertSet('activeShift', null)
        ->assertSee('Buka shift kasir')
        ->assertDontSee('Minyak 1L');
});

it('membuka shift dengan modal awal lalu menampilkan katalog', function () {
    Livewire::test(Pos::class)
        ->set('opening_cash_input', '250.000')
        ->set('opening_note', 'Modal dari bendahara')
        ->call('openShift')
        ->assertHasNoErrors()
        ->assertNotified('Shift dibuka')
        ->assertSee('Minyak 1L')
        ->assertSee('Modal Rp 250.000');

    $shift = PosShift::sole();

    expect($shift->cashier_id)->toBe($this->user->id)
        ->and((float) $shift->opening_cash)->toBe(250000.0)
        ->and($shift->opening_note)->toBe('Modal dari bendahara')
        ->and($shift->isOpen())->toBeTrue();
});

it('memakai shift yang sudah terbuka saat halaman kasir dibuka ulang', function () {
    $shift = openPosShift($this->user, 100000);

    Livewire::test(Pos::class)
        ->assertSet('activeShift.id', $shift->id)
        ->assertSee('Minyak 1L');
});

it('menyimpan shift aktif pada transaksi yang dibayar', function () {
    $shift = openPosShift($this->user);

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->call('checkout', '50.000')
        ->assertHasNoErrors()
        ->assertSet('showConfirmationModal', true);

    expect(PosTransaction::sole()->pos_shift_id)->toBe($shift->id);
});

it('menolak pembayaran bila shift sudah ditutup dari tab lain', function () {
    $shift = openPosShift($this->user);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal');

    app(PosShiftService::class)->close($shift, $this->user, 0);

    $component->call('checkout', '50.000')
        ->assertNotified('Shift belum dibuka')
        ->assertSet('activeShift', null)
        ->assertSee('Buka shift kasir');

    expect(PosTransaction::count())->toBe(0);
});

it('tidak membuka shift kedua saat shift sudah dibuka dari tab lain', function () {
    $component = Livewire::test(Pos::class);

    $shift = openPosShift($this->user);

    $component->call('openShift')
        ->assertNotified('Shift tidak bisa dibuka')
        ->assertSet('activeShift.id', $shift->id);

    expect(PosShift::count())->toBe(1);
});
