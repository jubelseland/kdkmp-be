<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\PosShiftService;
use App\Support\PermissionTeam;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Tutup Kasir',
        'slug' => 'koperasi-tutup-kasir',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Tutup',
        'slug' => 'toko-tutup',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-tutup', 'web');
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

    $this->shift = openPosShift($this->user, 100000);
    $this->actingAs($this->user);
});

/** Satu penjualan tunai Rp37.500 lewat layar kasir. */
function sellOneCash(): mixed
{
    return Livewire::test(Pos::class)
        ->call('addToOrder', test()->product->id)
        ->call('openCheckoutModal')
        ->call('checkout', '50.000')
        ->call('finishTransaction');
}

it('menampilkan rekap shift dan uang seharusnya di modal tutup kasir', function () {
    sellOneCash()
        ->mountAction('closeShift')
        ->assertActionMounted('closeShift')
        ->assertMountedActionModalSee(['Uang seharusnya di laci', 'Rp 137.500', 'Tunai']);
});

it('menutup shift yang sesuai lalu menampilkan layar rekap', function () {
    sellOneCash()
        ->callAction('closeShift', ['counted_cash' => 137500])
        ->assertNotified('Shift ditutup')
        ->assertSet('closedShiftId', $this->shift->id)
        ->assertSet('activeShift', null)
        ->assertSee('Shift ditutup')
        ->assertSee('Sesuai')
        ->call('finishShiftReport')
        ->assertSee('Buka shift kasir');

    $shift = $this->shift->fresh();

    expect($shift->isOpen())->toBeFalse()
        ->and((float) $shift->expected_cash)->toBe(137500.0)
        ->and((float) $shift->cash_difference)->toBe(0.0)
        ->and($shift->closed_by)->toBe($this->user->id);
});

it('mewajibkan catatan saat ada selisih kas', function () {
    sellOneCash()
        ->callAction('closeShift', ['counted_cash' => 130000])
        ->assertHasActionErrors(['closing_note' => 'required']);

    expect($this->shift->fresh()->isOpen())->toBeTrue();
});

it('mencatat kekurangan kas beserta catatannya', function () {
    sellOneCash()
        ->callAction('closeShift', ['counted_cash' => 130000, 'closing_note' => 'Salah kembalian'])
        ->assertNotified('Shift ditutup')
        ->assertSee('-Rp 7.500');

    expect((float) $this->shift->fresh()->cash_difference)->toBe(-7500.0)
        ->and($this->shift->fresh()->closing_note)->toBe('Salah kembalian');
});

it('tidak bisa tutup kasir selama keranjang masih berisi', function () {
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->assertActionDisabled('closeShift');

    expect($this->shift->fresh()->isOpen())->toBeTrue();
});

it('tidak menutup ulang shift yang sudah ditutup dari tab lain', function () {
    $component = Livewire::test(Pos::class);

    app(PosShiftService::class)->close($this->shift, $this->user, 100000);

    $component->callAction('closeShift', ['counted_cash' => 0])
        ->assertNotified('Shift sudah ditutup')
        ->assertSet('closedShiftId', null);

    expect((float) $this->shift->fresh()->counted_cash)->toBe(100000.0);
});

it('mengirim rekap ke printer Bluetooth setelah tutup kasir', function () {
    sellOneCash()
        ->callAction('closeShift', ['counted_cash' => 137500])
        ->call('printShiftReport')
        ->assertDispatched('doPrintReport', fn (string $event, array $params): bool => $params['report']['title'] === 'REKAP TUTUP KASIR'
            && in_array('Selisih                        0', $params['report']['lines'], true));
});

it('menampilkan uang tunai di laci dengan pemisah ribuan titik', function () {
    sellOneCash()
        ->mountAction('closeShift')
        ->assertFormFieldExists('counted_cash', 'mountedActionSchema0', fn (TextInput $field): bool => $field->getView() === 'filament-currency::currency-mask')
        ->setActionData(['counted_cash' => 137500])
        ->callMountedAction()
        ->assertNotified('Shift ditutup');

    expect((float) $this->shift->fresh()->counted_cash)->toBe(137500.0);
});
