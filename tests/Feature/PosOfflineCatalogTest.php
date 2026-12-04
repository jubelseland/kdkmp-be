<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function offlineCatalogCooperative(string $slug): Cooperative
{
    return Cooperative::create([
        'name' => "Koperasi {$slug}",
        'slug' => $slug,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function offlineCatalogCashier(Cooperative $cooperative): User
{
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-offline-test', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $cooperative->id);
    $user->unsetRelation('roles');

    return $user;
}

function offlineCatalogStore(Cooperative $cooperative): Store
{
    return Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko '.$cooperative->slug,
        'slug' => 'toko-'.$cooperative->slug,
        'is_active' => true,
        'is_official' => true,
    ]);
}

function offlineCatalogProduct(Cooperative $cooperative, Store $store, array $overrides = []): Product
{
    return Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'sku' => 'SKU-'.uniqid(),
        'name' => 'Beras 5kg',
        'slug' => 'beras-'.uniqid(),
        'purchase_price' => 50000,
        'selling_price' => 60000,
        'unit' => 'pcs',
        'stock_quantity' => 10,
        'is_active' => true,
        ...$overrides,
    ]);
}

beforeEach(function () {
    $this->cooperative = offlineCatalogCooperative('koperasi-offline');
    $this->store = offlineCatalogStore($this->cooperative);
    $this->cashier = offlineCatalogCashier($this->cooperative);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('menolak tamu dan pengguna tanpa izin kasir', function () {
    $this->getJson(route('pos.offline-catalog'))->assertUnauthorized();

    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]))
        ->getJson(route('pos.offline-catalog'))
        ->assertForbidden();
});

it('memuat produk, satuan, harga bertingkat, dan metode tunai milik koperasi kasir', function () {
    $product = offlineCatalogProduct($this->cooperative, $this->store);
    $unit = ProductUnit::create([
        'product_id' => $product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Pcs',
        'unit' => 'pcs',
        'conversion_factor' => 1,
        'selling_price' => 60000,
        'is_default' => true,
        'is_active' => true,
        'sort_order' => 1,
    ]);
    ProductUnitTier::create(['product_unit_id' => $unit->id, 'min_quantity' => 5, 'price' => 55000]);

    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);
    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer',
        'type' => 'bank_transfer',
        'payment_mode' => 'manual',
        'is_active' => true,
    ]);
    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Gateway',
        'type' => 'bank_transfer',
        'payment_mode' => 'automatic',
        'is_active' => true,
    ]);

    $other = offlineCatalogCooperative('koperasi-lain');
    offlineCatalogProduct($other, offlineCatalogStore($other), ['name' => 'Milik Orang Lain']);

    $response = $this->actingAs($this->cashier)
        ->getJson(route('pos.offline-catalog'))
        ->assertOk()
        ->assertHeader('Cache-Control')
        ->assertJsonPath('cooperative_id', $this->cooperative->id)
        ->assertJsonCount(1, 'products')
        ->assertJsonPath('products.0.name', 'Beras 5kg')
        ->assertJsonPath('products.0.units.0.tiers.0.min_quantity', 5)
        ->assertJsonPath('products.0.units.0.tiers.0.price', 55000)
        ->assertJsonCount(2, 'payment_methods')
        ->assertJsonPath('payment_methods.0.type', 'cash')
        ->assertJsonPath('payment_methods.0.is_cash', true)
        ->assertJsonPath('payment_methods.1.name', 'Transfer')
        ->assertJsonPath('payment_methods.1.is_cash', false);

    expect($response->getContent())->not->toContain('purchase_price')->not->toContain('Milik Orang Lain');
});

it('memberi satuan bawaan untuk produk lama tanpa satuan dan melewati produk nonaktif', function () {
    offlineCatalogProduct($this->cooperative, $this->store, ['name' => 'Gula', 'selling_price' => 15000]);
    offlineCatalogProduct($this->cooperative, $this->store, ['name' => 'Nonaktif', 'is_active' => false]);

    $this->actingAs($this->cashier)
        ->getJson(route('pos.offline-catalog'))
        ->assertOk()
        ->assertJsonCount(1, 'products')
        ->assertJsonPath('products.0.units.0.id', null)
        ->assertJsonPath('products.0.units.0.selling_price', 15000)
        ->assertJsonPath('products.0.units.0.conversion_factor', 1);
});

it('tidak mengirim ulang isi katalog bila versi klien masih sama', function () {
    offlineCatalogProduct($this->cooperative, $this->store);

    $version = $this->actingAs($this->cashier)->getJson(route('pos.offline-catalog'))->json('version');

    $this->getJson(route('pos.offline-catalog', ['version' => $version]))
        ->assertOk()
        ->assertJsonPath('unchanged', true)
        ->assertJsonMissingPath('products');

    offlineCatalogProduct($this->cooperative, $this->store, ['name' => 'Barang Baru']);

    $this->getJson(route('pos.offline-catalog', ['version' => $version]))
        ->assertJsonCount(2, 'products');
});

it('memuat skrip offline dan konfigurasinya di halaman kasir', function () {
    $this->actingAs($this->cashier)->withoutVite()
        ->get(PosPage::getUrl(panel: 'admin', tenant: $this->cooperative))
        ->assertOk()
        ->assertSee('PosOfflineConfig', escape: false)
        ->assertSee('js/pos-offline.js', escape: false)
        ->assertSee('pos-sw.js', escape: false)
        ->assertSee('posOfflineScreen({', escape: false)
        ->assertSee('transactionsUrl', escape: false)
        ->assertSee('Kasir Offline');

    expect(public_path('pos-sw.js'))->toBeFile()
        ->and(public_path('js/pos-offline.js'))->toBeFile();
});

it('tetap mengizinkan kasir saat konteks izin belum diaktifkan oleh panel', function () {
    offlineCatalogProduct($this->cooperative, $this->store);

    // Rute ini di luar panel Filament: tidak ada tenant, sehingga team izin awalnya global.
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $this->cashier->unsetRelation('roles');

    $this->actingAs($this->cashier)
        ->getJson(route('pos.offline-catalog'))
        ->assertOk()
        ->assertJsonCount(1, 'products');
});

it('layar offline memakai kelas tampilan yang sama dengan kasir online', function () {
    $offline = File::get(resource_path('views/filament/pos/offline-screen.blade.php'));

    foreach (['app-pos-grid', 'app-pos-card', 'app-pos-line', 'app-pos-qty', 'app-pos-stat', 'app-pos-btn-pay', 'app-pos-ribbon', 'app-pos-dialog'] as $class) {
        expect($offline)->toContain($class);
    }

    expect($offline)
        ->toContain('+ Tambah diskon transaksi')
        ->toContain('Uang kurang')
        ->not->toContain('Bayar Tunai');
});

it('layar offline membayar lewat modal Pembayaran seperti kasir online', function () {
    $offline = File::get(resource_path('views/filament/pos/offline-screen.blade.php'));
    $script = File::get(public_path('js/pos-offline-screen.js'));

    expect($offline)
        ->toContain('Bayar (F4)')
        ->toContain('x-show="checkoutOpen"')
        ->toContain('Enter untuk membayar · Esc untuk batal')
        ->toContain('Mode offline menerima tunai dan metode manual.')
        ->and($script)
        ->toContain('openCheckout()')
        ->toContain('closeCheckout()')
        ->toContain('this.checkoutOpen = false;');
});

it('menyertakan gambar QRIS metode manual di katalog offline', function () {
    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'QRIS Toko',
        'type' => 'qris',
        'payment_mode' => 'manual',
        'account_details' => ['qr_image' => 'https://example.test/qris/toko.png', 'merchant_name' => 'Koperasi Offline'],
        'is_active' => true,
    ]);

    $this->actingAs($this->cashier)
        ->getJson(route('pos.offline-catalog'))
        ->assertOk()
        ->assertJsonPath('payment_methods.0.qr_url', 'https://example.test/qris/toko.png')
        ->assertJsonPath('payment_methods.0.merchant_name', 'Koperasi Offline');

    expect(File::get(resource_path('views/filament/pos/offline-screen.blade.php')))
        ->toContain('app-pos-qris')
        ->and(File::get(public_path('js/pos-offline.js')))
        ->toContain('embedQrImages');
});

it('memuat anggota aktif milik koperasi kasir saja, tanpa kontak', function () {
    Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Siti Aktif', 'member_number' => 'A-001', 'membership_status' => 'active', 'phone' => '0811111']);
    Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Budi Keluar', 'member_number' => 'A-002', 'membership_status' => 'resigned', 'phone' => '0822222']);
    $other = offlineCatalogCooperative('koperasi-lain-anggota');
    Member::create(['cooperative_id' => $other->id, 'full_name' => 'Anggota Lain', 'member_number' => 'B-001', 'membership_status' => 'active', 'phone' => '0833333']);

    $response = $this->actingAs($this->cashier)
        ->getJson(route('pos.offline-catalog'))
        ->assertOk()
        ->assertJsonCount(1, 'members')
        ->assertJsonPath('members.0.name', 'Siti Aktif')
        ->assertJsonPath('members.0.number', 'A-001');

    expect($response->getContent())->not->toContain('0811111')->not->toContain('Anggota Lain')->not->toContain('Budi Keluar');
});

it('layar offline punya pemilih anggota dan menyimpan anggota di perangkat', function () {
    expect(File::get(resource_path('views/filament/pos/offline-screen.blade.php')))
        ->toContain('Cari & pilih anggota koperasi...')
        ->toContain('useMember()')
        ->toContain('harga anggota')
        ->and(File::get(public_path('js/pos-offline-screen.js')))
        ->toContain('pickMember(item)')
        ->toContain('member_id: this.member?.id ?? null')
        ->and(File::get(public_path('js/pos-offline.js')))
        ->toContain('createObjectStore("members"')
        ->toContain('member_id: record.member_id ?? null');
});

it('pemilih anggota offline hanya menandai satu tipe pembeli dan membuka daftar saat kolomnya dipakai', function () {
    $view = File::get(resource_path('views/filament/pos/offline-screen.blade.php'));
    $script = File::get(public_path('js/pos-offline-screen.js'));

    expect($view)
        ->toContain('x-bind:aria-pressed="! member && ! memberMode"')
        ->toContain('x-on:click="memberListOpen = true"')
        ->not->toContain('x-on:focus="memberListOpen = true"')
        ->and($script)->not->toContain('this.$refs.memberSearch?.focus()');
});

it('mendeteksi offline dari jangkauan server, bukan hanya status jaringan browser', function () {
    $this->get('/up')->assertOk();

    $this->actingAs($this->cashier)
        ->get(PosPage::getUrl(panel: 'admin', tenant: $this->cooperative))
        ->assertSee('healthUrl', escape: false);

    expect(File::get(public_path('js/pos-offline.js')))
        ->toContain('async function serverReachable()')
        ->toContain('fetch(config.healthUrl')
        ->toContain('const PROBE_FAILURES_TO_OFFLINE = 2;')
        ->toContain('++failedProbes >= PROBE_FAILURES_TO_OFFLINE')
        ->toContain('if (state.syncing || !state.online)');
});

it('menyalin transaksi offline menjadi objek biasa sebelum disimpan agar proxy Alpine tidak gagal disimpan', function () {
    expect(File::get(public_path('js/pos-offline.js')))
        ->toContain('...JSON.parse(JSON.stringify(transaction)),');
});

it('menyertakan subpath APP_URL di semua URL mode offline kasir', function () {
    $pageUrl = PosPage::getUrl(panel: 'admin', tenant: $this->cooperative);

    // Di server GitLab aplikasi berada di /kdkmp-cms; proxy membuang prefiks sebelum sampai ke Laravel.
    URL::forceRootUrl('http://example.test/kdkmp-cms');

    $html = $this->actingAs($this->cashier)->withoutVite()->get($pageUrl)->assertOk()->getContent();

    preg_match("/window\.PosOfflineConfig = JSON\.parse\('(.*?)'\)/", $html, $matches);
    $config = json_decode(json_decode('"'.$matches[1].'"'), true);

    expect($config)
        ->catalogUrl->toBe('http://example.test/kdkmp-cms/pos/offline-catalog')
        ->transactionsUrl->toBe('http://example.test/kdkmp-cms/pos/offline-transactions')
        ->healthUrl->toBe('http://example.test/kdkmp-cms/up')
        ->swUrl->toBe('http://example.test/kdkmp-cms/pos-sw.js');

    expect(File::get(public_path('js/pos-offline.js')))
        ->toContain('scope: workerScope()')
        ->not->toContain('scope: "/"')
        ->and(File::get(public_path('pos-sw.js')))
        ->toContain('const BASE = new URL("./", self.location.href).pathname;');
});
