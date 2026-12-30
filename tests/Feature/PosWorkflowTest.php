<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Alur',
        'slug' => 'koperasi-alur',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Alur',
        'slug' => 'toko-alur',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-alur', 'web');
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

    openPosShift($this->user);
    $this->actingAs($this->user);
});

it('memilih metode tunai sejak halaman dibuka', function () {
    Livewire::test(Pos::class)
        ->assertSet('payment_method_id', $this->cash->id)
        ->assertSet('is_cash', true);
});

it('tidak memilih metode apa pun bila koperasi tidak punya metode tunai', function () {
    $this->cash->update(['is_active' => false]);

    Livewire::test(Pos::class)->assertSet('payment_method_id', null);
});

it('menyelesaikan transaksi tunai tanpa memilih metode pembayaran', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->call('checkout', '50.000')
        ->assertHasNoErrors()
        ->assertSet('showConfirmationModal', true)
        ->assertSee('Transaksi baru (Enter)')
        ->assertDontSee('Modal akan tertutup');

    expect(PosTransaction::sole()->payment_method_id)->toBe($this->cash->id);
});

it('kembali ke tunai untuk pembeli berikutnya setelah transaksi non-tunai', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->set('payment_method_id', $this->transfer->id)
        ->assertSet('is_cash', false)
        ->call('checkout')
        ->assertSet('payment_method_id', $this->cash->id)
        ->assertSet('is_cash', true);

    expect(PosTransaction::sole()->payment_method_id)->toBe($this->transfer->id);
});

it('menawarkan nominal cepat sesuai total belanja', function (float $total, array $expected) {
    $component = Livewire::test(Pos::class)->set('grand_total', $total);

    expect($component->instance()->quickCashAmounts())->toBe($expected);
})->with([
    'kecil' => [4000, [5000, 10000, 20000, 50000, 100000]],
    'sedang' => [37500, [40000, 50000, 100000]],
    'pas pada pecahan' => [50000, [60000, 100000]],
    'besar' => [1_234_000, [1_235_000, 1_240_000, 1_250_000, 1_300_000]],
    'kosong' => [0, []],
]);

it('menolak nominal bayar yang tidak wajar', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('checkout', '8999999000010')
        ->assertHasErrors('cash_received');

    expect(PosTransaction::count())->toBe(0);
});

it('menutup layar sukses saat lanjut ke transaksi baru', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('checkout', '50.000')
        ->call('finishTransaction')
        ->assertSet('showConfirmationModal', false)
        ->assertSet('orderToPrint', null)
        ->assertSet('order_items', []);
});

it('menyediakan shortcut keyboard di kasir', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->assertSeeHtml('x-on:keydown.window.f2.prevent')
        ->assertSeeHtml('x-on:keydown.window.f4.prevent')
        ->call('openCheckoutModal')
        ->assertSeeHtml('x-on:keydown.escape.window="$wire.closeCheckoutModal()"')
        ->assertSeeHtml('x-on:keydown.window="posQuickCashKeys($event, $el)"')
        ->assertSeeHtml('x-on:keydown.enter.prevent="$event.repeat || handleSubmit()"');
});
