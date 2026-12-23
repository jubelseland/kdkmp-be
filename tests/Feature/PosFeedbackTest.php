<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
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
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Pesan',
        'slug' => 'koperasi-pesan',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Pesan',
        'slug' => 'toko-pesan',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-pesan', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $store->id,
        'name' => 'Kopi Bubuk',
        'slug' => 'kopi-bubuk',
        'sku' => 'KP1',
        'unit' => 'pcs',
        'purchase_price' => 8000,
        'selling_price' => 10000,
        'stock_quantity' => 20,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 20,
        'unit_cost' => 8000,
        'opened_at' => now(),
    ]);
    $this->product->ensureDefaultUnit();

    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    openPosShift($this->user);
    $this->actingAs($this->user);
});

function posSale(object $test): mixed
{
    return Livewire::test(Pos::class)
        ->call('addToOrder', $test->product->id)
        ->call('checkout', '10.000');
}

it('memperingatkan kasir saat jurnal penjualan gagal dibuat', function () {
    posSale($this)
        ->assertNotified('Jurnal penjualan belum terbentuk')
        ->assertSet('showConfirmationModal', true);

    expect(PosTransaction::count())->toBe(1);
});

it('tidak memperingatkan apa pun saat jurnal berhasil dibuat', function () {
    foreach ([
        ['1101', 'asset', 'debit'],
        ['1111', 'asset', 'debit'],
        ['4102', 'revenue', 'credit'],
        ['5101', 'expense', 'debit'],
    ] as [$code, $type, $balance]) {
        ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => $code,
            'name' => "Akun {$code}",
            'account_type' => $type,
            'category' => 'Uji',
            'normal_balance' => $balance,
            'is_active' => true,
        ]);
    }

    posSale($this)->assertNotNotified('Jurnal penjualan belum terbentuk');
});

it('tidak menampilkan detail teknis saat checkout gagal karena galat database', function () {
    Exceptions::fake();
    PosTransactionDetail::creating(fn () => DB::select('SELECT * FROM tabel_yang_tidak_ada'));

    posSale($this)->assertNotified(
        Notification::make()
            ->title('Checkout gagal')
            ->body('Transaksi tidak disimpan. Coba lagi; bila berulang, hubungi admin.')
            ->danger()
    );

    expect(PosTransaction::count())->toBe(0);
    Exceptions::assertReportedCount(1);
});

it('tetap membuka layar sukses setelah cetak agar bisa diulang', function () {
    $component = posSale($this);
    $orderId = $component->get('orderToPrint');

    $component->call('printBluetooth')
        ->assertDispatched('doPrintReceipt')
        ->assertSet('showConfirmationModal', true)
        ->assertSet('orderToPrint', $orderId);
});

it('memberi tahu stok hampir habis sekali saja', function () {
    $this->product->update(['stock_quantity' => 4]);

    $component = Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->assertNotified('Stok hampir habis');

    $component->call('addToOrder', $this->product->id)->assertNotNotified('Stok hampir habis');
});

it('meminta konfirmasi sebelum mengosongkan keranjang', function () {
    Livewire::test(Pos::class)
        ->assertDontSee('Kosongkan')
        ->call('addToOrder', $this->product->id)
        ->mountAction('clearCart')
        ->assertActionMounted('clearCart')
        ->assertCount('order_items', 1)
        ->callMountedAction()
        ->assertCount('order_items', 0);
});

it('menyambung dan mencetak tanpa dialog browser', function (string $path) {
    expect(File::get(base_path($path)))->not->toContain('alert(');
})->with([
    'public/js/printer-thermal.js',
    'resources/views/filament/pos/reprint-bluetooth-modal.blade.php',
]);
