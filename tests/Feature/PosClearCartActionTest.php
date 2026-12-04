<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Keranjang',
        'slug' => 'koperasi-keranjang',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Keranjang',
        'slug' => 'toko-keranjang',
        'is_active' => true,
        'is_official' => true,
    ]);
    $this->product = Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'sku' => 'KRJ-1',
        'name' => 'Gula',
        'slug' => 'gula-krj',
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'unit' => 'pcs',
        'stock_quantity' => 10,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $cooperative->id,
        'quantity_remaining' => 10,
        'unit_cost' => 10000,
        'opened_at' => now(),
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-keranjang', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $cooperative->id);
    $user->unsetRelation('roles');

    openPosShift($user);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('menampilkan tombol kosongkan dengan konfirmasi modal Filament hanya saat keranjang berisi', function () {
    Livewire::test(Pos::class)
        ->assertDontSee('Kosongkan')
        ->call('addToOrder', $this->product->id)
        ->assertSee('Kosongkan');
});

it('mengosongkan keranjang setelah dikonfirmasi lewat modal', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->assertCount('order_items', 1)
        ->mountAction('clearCart')
        ->assertActionMounted('clearCart')
        ->callMountedAction()
        ->assertCount('order_items', 0);
});

it('tidak mengosongkan keranjang bila modal dibatalkan', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->mountAction('clearCart')
        ->unmountAction()
        ->assertCount('order_items', 1);
});
