<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PosTransactions\Pages\ViewPosTransaction;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Policies\PosTransactionPolicy;
use App\Services\PosRefundService;
use App\Services\PosShiftService;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Kontrol Kasir',
        'slug' => 'koperasi-kontrol-kasir',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Kontrol',
        'slug' => 'toko-kontrol',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras',
        'sku' => 'BRS1',
        'unit' => 'pcs',
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'stock_quantity' => 20,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 20,
        'unit_cost' => 10000,
        'opened_at' => now(),
    ]);
    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);
});

/** Penjualan tunai 1 barang (Rp15.000) pada shift tertentu. */
function controlSale(?PosShift $shift = null): PosTransaction
{
    $transaction = PosTransaction::create([
        'cooperative_id' => test()->cooperative->id,
        'store_id' => test()->store->id,
        'cashier_id' => test()->user->id,
        'pos_shift_id' => $shift?->id,
        'payment_method_id' => test()->cash->id,
        'subtotal' => 15000,
        'total_amount' => 15000,
        'cash_received' => 15000,
        'change_amount' => 0,
        'status' => 'completed',
    ]);

    PosTransactionDetail::create([
        'pos_transaction_id' => $transaction->id,
        'product_id' => test()->product->id,
        'product_name' => 'Beras',
        'sku' => 'BRS1',
        'conversion_factor' => 1,
        'quantity' => 1,
        'unit_price' => 15000,
        'cost_price' => 10000,
        'subtotal' => 15000,
        'profit' => 5000,
    ]);

    // Detail dibuat tanpa alokasi FIFO, jadi lapisan disamakan manual dengan stok.
    ProductStockLayer::query()->first()->decrement('quantity_remaining', 1);

    return $transaction;
}

/** @param  list<string>  $permissions */
function grantControl(User $user, array $permissions): User
{
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $role = Role::findOrCreate('peran-kontrol-'.$user->id, 'web');
    foreach ($permissions as $name) {
        $role->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $user->cooperative_id);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    return $user;
}

function controlStock(): int
{
    return test()->product->fresh()->stock_quantity;
}

it('menolak hapus massal tanpa izin', function () {
    $this->actingAs(grantControl($this->user, ['ViewAny:PosTransaction', 'ViewAny:Order']));

    expect(PosTransactionResource::canDeleteAny())->toBeFalse()
        ->and(OrderResource::canDeleteAny())->toBeFalse();

    grantControl($this->user, ['DeleteAny:PosTransaction', 'DeleteAny:Order']);

    expect(PosTransactionResource::canDeleteAny())->toBeTrue()
        ->and(OrderResource::canDeleteAny())->toBeTrue();
});

it('hanya mengizinkan return bagi pemegang izin', function () {
    $transaction = controlSale();

    expect(grantControl($this->user, ['View:PosTransaction'])->can('refund', $transaction))->toBeFalse()
        ->and(grantControl($this->user, [PosTransactionPolicy::REFUND_PERMISSION])->can('refund', $transaction))->toBeTrue();
});

it('menyediakan aksi return di halaman detail sesuai izin', function () {
    $transaction = controlSale();
    $this->actingAs(grantControl($this->user, ['ViewAny:PosTransaction', 'View:PosTransaction']));
    bootControlPanel($this->cooperative);

    Livewire\Livewire::test(ViewPosTransaction::class, ['record' => $transaction->id])
        ->assertActionHidden('mark_as_refunded');

    grantControl($this->user, [PosTransactionPolicy::REFUND_PERMISSION]);

    Livewire\Livewire::test(ViewPosTransaction::class, ['record' => $transaction->id])
        ->callAction('mark_as_refunded', ['refund_source' => 'outside', 'refund_reason' => 'Barang rusak'])
        ->assertNotified('Return berhasil diproses');

    expect($transaction->fresh()->isRefunded())->toBeTrue()
        ->and($transaction->fresh()->refunded_by)->toBe($this->user->id)
        ->and(controlStock())->toBe(20);
});

it('mengurangi uang laci shift yang mengembalikan uang shift lama', function () {
    $scope = ['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id];
    $old = PosShift::factory()->closed()->create($scope);
    $current = PosShift::factory()->create([...$scope, 'opening_cash' => 100000]);
    $transaction = controlSale($old);
    $service = app(PosRefundService::class);

    expect($service->needsRefundSource($transaction))->toBeTrue();

    $service->refund($transaction, $this->user, 'Salah beli', $current->id);
    $summary = app(PosShiftService::class)->summarize($current);

    expect($summary['cash_refunds'])->toBe(15000.0)
        ->and($summary['expected_cash'])->toBe(85000.0);
});

it('tidak memotong dua kali bila diretur di shift asalnya', function () {
    $current = PosShift::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'opening_cash' => 100000,
    ]);
    $transaction = controlSale($current);

    app(PosRefundService::class)->refund($transaction, $this->user, 'Batal', $current->id);
    $summary = app(PosShiftService::class)->summarize($current);

    expect($summary['expected_cash'])->toBe(100000.0)
        ->and($transaction->fresh()->refund_shift_id)->toBeNull();
});

it('menolak return kedua atas transaksi yang sama', function () {
    $transaction = controlSale();
    app(PosRefundService::class)->refund($transaction, $this->user, 'Pertama');

    expect(fn () => app(PosRefundService::class)->refund($transaction, $this->user, 'Kedua'))
        ->toThrow(RuntimeException::class)
        ->and(controlStock())->toBe(20);
});

it('mengembalikan stok tepat sekali pada setiap jalur hapus', function (Closure $steps, int $expected) {
    $transaction = controlSale();
    expect(controlStock())->toBe(19);

    $steps($transaction);

    expect(controlStock())->toBe($expected)
        ->and((int) ProductStockLayer::query()->sum('quantity_remaining'))->toBe($expected);
})->with([
    'return lalu hapus' => [function (PosTransaction $t) {
        $t->update(['status' => 'refunded']);
        $t->delete();
    }, 20],
    'return lalu hapus permanen' => [function (PosTransaction $t) {
        $t->update(['status' => 'refunded']);
        $t->forceDelete();
    }, 20],
    'hapus' => [fn (PosTransaction $t) => $t->delete(), 20],
    'hapus lalu hapus permanen' => [function (PosTransaction $t) {
        $t->delete();
        $t->forceDelete();
    }, 20],
    'hapus permanen langsung' => [fn (PosTransaction $t) => $t->forceDelete(), 20],
    'hapus lalu pulihkan' => [function (PosTransaction $t) {
        $t->delete();
        $t->restore();
    }, 19],
]);

function bootControlPanel(Cooperative $cooperative): void
{
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Filament\Facades\Filament::setTenant($cooperative, isQuiet: true);
}
