<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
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
        'name' => 'Koperasi Bayar',
        'slug' => 'koperasi-bayar',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Bayar',
        'slug' => 'toko-bayar',
        'is_active' => true,
        'is_official' => true,
    ]);
    $this->product = Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'sku' => 'BYR-1',
        'name' => 'Beras',
        'slug' => 'beras-byr',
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
    PaymentMethod::create(['cooperative_id' => $cooperative->id, 'name' => 'Cash', 'type' => 'cash', 'is_active' => true]);
    PaymentMethod::create(['cooperative_id' => $cooperative->id, 'name' => 'Transfer Bank', 'type' => 'bank_transfer', 'is_active' => true]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-bayar', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $cooperative->id);
    $user->unsetRelation('roles');

    openPosShift($user);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('menampilkan ringkasan pembeli, metode sebagai tombol pilihan, dan tombol bayar bernominal', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->assertSee('Pembeli:')
        ->assertSee('Ubah')
        ->assertSee('role="radiogroup"', escape: false)
        ->assertSee('Transfer Bank')
        ->assertSee('Nama pelanggan')
        ->assertSee('Bayar Rp 15.000')
        ->assertSee('Enter untuk membayar');
});

it('menyembunyikan subtotal bila tidak ada diskon dan tidak pernah menampilkan kembalian minus', function () {
    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->assertDontSee('Kembalian Rp -')
        ->assertSee('shortfall', escape: false);

    $kartuTotal = fn (string $html): string => (string) str($html)
        ->after('app-pos-stat app-pos-stat-primary')
        ->before('Total bayar');

    expect($kartuTotal($component->html()))->not->toContain('Subtotal');
});

it('menampilkan subtotal dan diskon hanya saat ada diskon', function () {
    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->set('discount_amount_input', '5.000')
        ->call('openCheckoutModal')
        ->assertSee('Bayar Rp 10.000');

    $kartuTotal = (string) str($component->html())
        ->after('app-pos-stat app-pos-stat-primary')
        ->before('Total bayar');

    expect($kartuTotal)->toContain('Subtotal')->toContain('Diskon');
});

it('memilih metode lewat tombol mengganti tampilan tunai dan non-tunai', function () {
    $transferId = PaymentMethod::query()->where('type', 'bank_transfer')->value('id');

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->assertSee('Nominal Bayar')
        ->set('payment_method_id', $transferId)
        ->assertDontSee('Nominal Bayar')
        ->assertSee('Pembayaran non-tunai');
});

it('menampilkan pita hampir habis pada kartu produk bila stok menipis', function () {
    Livewire::test(Pos::class)->assertDontSee('app-pos-ribbon', escape: false);

    $this->product->update(['stock_quantity' => 1]);

    Livewire::test(Pos::class)->assertSee('app-pos-ribbon', escape: false);
});

it('merapikan panel diskon transaksi: label jelas, bantuan singkat, persen dan nominal saling menggantikan', function () {
    $view = File::get(resource_path('views/livewire/pos.blade.php'));
    $script = File::get(resource_path('views/filament/pages/pos.blade.php'));

    expect($view)
        ->toContain('+ Tambah diskon transaksi')
        ->toContain('Diskon item')
        ->toContain('Isi salah satu: persen atau nominal')
        ->not->toContain('Subtotal di bawah sudah')
        ->and($script)
        ->toContain("model === 'discountAmountInput' && raw !== ''")
        ->toContain("this.discountAmountInput = '';");
});

it('menampilkan gambar QRIS di modal saat metode QRIS dipilih', function () {
    $qris = PaymentMethod::create([
        'cooperative_id' => $this->product->cooperative_id,
        'name' => 'QRIS Toko',
        'type' => 'qris',
        'payment_mode' => 'manual',
        'account_details' => ['qr_image' => 'https://example.test/qris/toko.png', 'merchant_name' => 'Koperasi Bayar'],
        'is_active' => true,
    ]);

    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->assertDontSee('app-pos-qris', escape: false)
        ->set('payment_method_id', $qris->id)
        ->assertSee('app-pos-qris', escape: false)
        ->assertSee('https://example.test/qris/toko.png', escape: false)
        ->assertSee('Koperasi Bayar')
        ->assertSee('Pindai untuk membayar Rp 15.000');
});

it('membuat judul dan tombol aksi modal Pembayaran menempel dengan isi yang bisa di-scroll', function () {
    foreach (['views/livewire/pos.blade.php', 'views/filament/pos/offline-screen.blade.php'] as $view) {
        expect(File::get(resource_path($view)))
            ->toContain('app-pos-dialog-head')
            ->toContain('app-pos-dialog-body')
            ->toContain('app-pos-dialog-foot');
    }

    expect(File::get(resource_path('css/filament/shared/pos.css')))
        ->toContain('.app-pos-dialog-body')
        ->toContain('scrollbar-color: transparent transparent');
});

it('menampilkan pita Stok Menipis dan pita Harga Anggota di pojok kartu produk', function () {
    $this->product->update(['stock_quantity' => 1, 'member_selling_price' => 14000]);
    $member = Member::create([
        'cooperative_id' => $this->product->cooperative_id,
        'full_name' => 'Siti Pita',
        'member_number' => 'P-001',
        'membership_status' => 'active',
    ]);

    Livewire::test(Pos::class)
        ->assertSee('Stok Menipis')
        ->assertDontSee('Hampir habis')
        ->assertDontSee('app-pos-ribbon-member', escape: false)
        ->set('member_id', $member->id)
        ->assertSee('app-pos-ribbon-member', escape: false)
        ->assertSee('Harga Anggota');

    expect(File::get(resource_path('views/filament/pos/offline-screen.blade.php')))
        ->toContain('Stok Menipis')
        ->toContain('hasMemberPrice(product)')
        ->not->toContain('Hampir habis');
});

it('mengosongkan keranjang online yang sudah dibayar di kasir offline', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->call('discardCartMovedOffline')
        ->assertSet('order_items', [])
        ->assertSet('showCheckoutModal', false)
        ->assertSet('member_id', null);

    expect(session('orderItems'))->toBeNull();
});

it('menawarkan simpan offline saat server tak terjangkau ketika membayar', function () {
    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->call('openCheckoutModal')
        ->assertSee('posGuardPayment(() => $wire.checkout(this.cashInput))', escape: false)
        ->assertSee('Simpan sebagai transaksi offline')
        ->assertSee('pos-offline-takeover', escape: false);

    $transferId = PaymentMethod::query()->where('type', 'bank_transfer')->value('id');
    $component->set('payment_method_id', $transferId)
        ->assertSee('posGuardPayment(() => $wire.checkout())', escape: false)
        ->assertDontSee('wire:submit="checkout"', escape: false);

    expect(File::get(public_path('js/pos-offline-screen.js')))
        ->toContain('async function posGuardPayment(call)')
        ->toContain('function posReadOnlineSale()')
        ->toContain('importOnlineSale()')
        ->toContain('wire.discardCartMovedOffline()')
        ->and(File::get(resource_path('views/filament/pos/offline-screen.blade.php')))
        ->toContain('Pindahkan ke sini')
        ->and(File::get(public_path('js/pos-offline.js')))
        ->toContain('checkConnection: serverReachable');
});
