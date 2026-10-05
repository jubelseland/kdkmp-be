<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\CreateMonitoring;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\ReportingPeriod;
use App\Models\Store;
use App\Models\User;
use App\Services\Pimpinan\MonitoringFormPrefillService;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array{0: Cooperative, 1: Store, 2: User, 3: PaymentMethod}
 */
function makePrefillCommerce(Cooperative $cooperative): array
{
    $cashier = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Prefill',
        'slug' => 'toko-prefill-'.uniqid(),
        'is_active' => true,
    ]);
    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    return [$cooperative, $store, $cashier, $paymentMethod];
}

it('mengisi prefill omset dan anggota dari data sistem', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Prefill',
        'slug' => 'koperasi-prefill-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    [, $store, $cashier, $paymentMethod] = makePrefillCommerce($cooperative);

    PosTransaction::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_number' => 'POS-PREFILL-1',
        'subtotal' => 1_250_000,
        'total_amount' => 1_250_000,
        'transaction_date' => '2026-02-10',
        'status' => 'completed',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Pria',
        'nik' => '3201010101010001',
        'gender' => 'male',
        'membership_status' => 'active',
    ]);
    Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Wanita',
        'nik' => '3201010101010002',
        'gender' => 'female',
        'membership_status' => 'active',
    ]);
    Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Wanita 2',
        'nik' => '3201010101010003',
        'gender' => 'female',
        'membership_status' => 'active',
    ]);

    $prefill = app(MonitoringFormPrefillService::class)->for($cooperative, $period);

    expect($prefill['business_volume_override'])->toBe(1_250_000.0)
        ->and($prefill['members_male'])->toBe(1)
        ->and($prefill['members_female'])->toBe(2);
});

it('mengisi form create monitoring saat periode dipilih', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Prefill Form',
        'slug' => 'koperasi-prefill-form-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    [, $store, $cashier, $paymentMethod] = makePrefillCommerce($cooperative);

    PosTransaction::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_number' => 'POS-PREFILL-FORM-1',
        'subtotal' => 500_000,
        'total_amount' => 500_000,
        'transaction_date' => '2026-05-01',
        'status' => 'completed',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Budi',
        'nik' => '3201010101010099',
        'gender' => 'male',
        'membership_status' => 'active',
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(CreateMonitoring::class, [
        'parentRecord' => $cooperative,
    ])
        ->fillForm([
            'reporting_period_id' => $period->id,
            'status' => 'sudah',
        ])
        ->assertFormSet([
            'business_volume_override' => 500_000.0,
            'members_male' => 1,
        ]);
});
