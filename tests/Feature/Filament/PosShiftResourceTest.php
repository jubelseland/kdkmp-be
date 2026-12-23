<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\PosShifts\Pages\ListPosShifts;
use App\Filament\Resources\PosShifts\Pages\ViewPosShift;
use App\Filament\Resources\PosShifts\PosShiftResource;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\PosShiftPermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function shiftCooperative(string $slug): array
{
    $cooperative = Cooperative::create([
        'name' => "Koperasi {$slug}",
        'slug' => $slug,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => "Toko {$slug}",
        'slug' => "toko-{$slug}",
        'is_active' => true,
        'is_official' => true,
    ]);

    $cashier = User::factory()->create(['cooperative_id' => $cooperative->id, 'name' => "Kasir {$slug}"]);

    return [$cooperative, $store, $cashier];
}

beforeEach(function () {
    [$this->cooperative, $this->store, $this->cashier] = shiftCooperative('koperasi-shift');

    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->openShift = PosShift::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => now()->subHours(2),
        'opening_cash' => 100000,
    ]);

    $this->closedShift = PosShift::factory()->closed(95000)->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => User::factory()->create(['cooperative_id' => $this->cooperative->id])->id,
        'opened_at' => now()->subDay(),
        'opening_cash' => 100000,
        'closing_note' => 'Kurang kembalian',
    ]);

    PosTransaction::create([
        'store_id' => $this->store->id,
        'cooperative_id' => $this->cooperative->id,
        'cashier_id' => $this->cashier->id,
        'pos_shift_id' => $this->openShift->id,
        'customer_name' => 'Umum',
        'subtotal' => 40000,
        'total_amount' => 40000,
        'payment_method_id' => $this->cash->id,
        'cash_received' => 40000,
        'status' => 'completed',
        'transaction_date' => now(),
    ]);

    Gate::before(fn () => true);
    $this->manager = User::factory()->ops()->create(['name' => 'Bendahara Toko']);
    $this->actingAs($this->manager);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    // Daftarkan scope tenant seperti middleware panel pada request sungguhan.
    PosShiftResource::registerTenancyModelGlobalScope(Filament::getPanel('admin'));
});

it('membuka halaman riwayat shift', function () {
    $this->withoutVite()
        ->get(PosShiftResource::getUrl('index', panel: 'admin', tenant: $this->cooperative))
        ->assertOk()
        ->assertSee('Shift Kasir');
});

it('hanya menampilkan shift milik koperasi aktif', function () {
    [$otherCooperative, $otherStore, $otherCashier] = shiftCooperative('koperasi-lain');
    $foreignShift = PosShift::factory()->create([
        'cooperative_id' => $otherCooperative->id,
        'store_id' => $otherStore->id,
        'cashier_id' => $otherCashier->id,
    ]);

    Livewire::test(ListPosShifts::class)
        ->assertCanSeeTableRecords([$this->openShift, $this->closedShift])
        ->assertCanNotSeeTableRecords([$foreignShift]);
});

it('menyaring shift yang punya selisih kas dan yang masih terbuka', function () {
    Livewire::test(ListPosShifts::class)
        ->filterTable('has_difference', true)
        ->assertCanSeeTableRecords([$this->closedShift])
        ->assertCanNotSeeTableRecords([$this->openShift])
        ->resetTableFilters()
        ->filterTable('status', PosShift::STATUS_OPEN)
        ->assertCanSeeTableRecords([$this->openShift])
        ->assertCanNotSeeTableRecords([$this->closedShift]);
});

it('menampilkan posisi kas berjalan untuk shift yang masih terbuka', function () {
    Livewire::test(ViewPosShift::class, ['record' => $this->openShift->getRouteKey()])
        ->assertSee('Shift masih terbuka')
        ->assertSee('Kasir koperasi-shift')
        ->assertSee('140.000');
});

it('menutup paksa shift yang terlupa dengan alasan dan penutupnya tercatat', function () {
    Livewire::test(ListPosShifts::class)
        ->callAction(TestAction::make('force_close_shift')->table($this->openShift), [
            'counted_cash' => 140000,
            'closing_note' => 'Kasir lupa tutup shift',
        ])
        ->assertNotified('Shift ditutup');

    $shift = $this->openShift->fresh();

    expect($shift->isOpen())->toBeFalse()
        ->and($shift->closed_by)->toBe($this->manager->id)
        ->and((float) $shift->expected_cash)->toBe(140000.0)
        ->and((float) $shift->cash_difference)->toBe(0.0)
        ->and($shift->closing_note)->toBe('[Ditutup paksa oleh Bendahara Toko] Kasir lupa tutup shift');
});

it('mewajibkan alasan saat tutup paksa', function () {
    Livewire::test(ListPosShifts::class)
        ->callAction(TestAction::make('force_close_shift')->table($this->openShift), ['counted_cash' => 140000])
        ->assertHasActionErrors(['closing_note' => 'required']);

    expect($this->openShift->fresh()->isOpen())->toBeTrue();
});

it('menampilkan uang tunai tutup paksa dengan pemisah ribuan titik', function () {
    Livewire::test(ListPosShifts::class)
        ->mountAction(TestAction::make('force_close_shift')->table($this->openShift))
        ->assertFormFieldExists('counted_cash', 'mountedActionSchema0', fn (TextInput $field): bool => $field->getView() === 'filament-currency::currency-mask');
});

it('hanya menawarkan tutup paksa untuk shift terbuka dan cetak ulang untuk shift tertutup', function () {
    Livewire::test(ListPosShifts::class)
        ->assertActionVisible(TestAction::make('force_close_shift')->table($this->openShift))
        ->assertActionHidden(TestAction::make('force_close_shift')->table($this->closedShift))
        ->assertActionVisible(TestAction::make('reprint_shift_bluetooth')->table($this->closedShift))
        ->assertActionHidden(TestAction::make('reprint_shift_bluetooth')->table($this->openShift));
});

it('membuat izin riwayat dan tutup paksa shift lewat seeder', function () {
    $this->seed(PosShiftPermissionSeeder::class);

    expect(Permission::query()->whereIn('name', ['ViewAny:PosShift', 'View:PosShift', 'ForceClose:PosShift'])->count())->toBe(3);
});
