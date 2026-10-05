<?php

use App\Enums\CooperativeType;
use App\Enums\MonitoringStatus;
use App\Filament\Pimpinan\Pages\Dashboard as PimpinanDashboard;
use App\Filament\Pimpinan\Widgets\PimpinanAlerts;
use App\Filament\Pimpinan\Widgets\PimpinanKdkmpStats;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\District;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReportingPeriod;
use App\Models\Store;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\KdkmpOverviewService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeDashboardPeriod(int $year, int $quarter, ?string $start = null, ?string $end = null): ReportingPeriod
{
    $start ??= sprintf('%d-%02d-01', $year, ($quarter - 1) * 3 + 1);

    return ReportingPeriod::create([
        'year' => $year,
        'quarter' => $quarter,
        'start_date' => $start,
        'end_date' => $end ?? now()->parse($start)->addMonths(3)->subDay()->toDateString(),
        'status' => 'open',
    ]);
}

it('menampilkan pemetaan 4 warna dan alert prioritas di dashboard pimpinan', function (): void {
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanDashboard::class)
        ->assertSuccessful()
        ->assertSee('Pemakaian sistem')
        ->assertSee('Pemetaan 4 warna')
        ->assertSee('Intervensi segera')
        ->assertSee('Peringatan')
        ->assertSee('prioritas intervensi')
        ->assertSee('perlu pembinaan')
        ->assertSee('Rekomendasi belum ditindaklanjuti')
        ->assertDontSee('Draft MVP: worst-wins');
});

it('mempersempit ringkasan KdkmpOverviewService sesuai filter kecamatan yang dipakai dashboard', function (): void {
    $suffix = (string) random_int(1000, 9999);

    $province = Province::create(['code' => substr($suffix, 0, 2), 'name' => 'Provinsi Dashboard '.$suffix]);
    $regency = Regency::create(['code' => $suffix, 'name' => 'Kabupaten Dashboard '.$suffix, 'province_id' => $province->id]);
    $districtA = District::create(['code' => 'A'.$suffix, 'name' => 'Kecamatan Dashboard A '.$suffix, 'regency_id' => $regency->id]);
    $districtB = District::create(['code' => 'B'.$suffix, 'name' => 'Kecamatan Dashboard B '.$suffix, 'regency_id' => $regency->id]);
    $villageA = Village::create(['code' => 'VA'.$suffix, 'name' => 'Desa Dashboard A '.$suffix, 'district_id' => $districtA->id]);
    $villageB = Village::create(['code' => 'VB'.$suffix, 'name' => 'Desa Dashboard B '.$suffix, 'district_id' => $districtB->id]);

    Cooperative::create([
        'name' => 'Koperasi Dashboard A '.$suffix,
        'slug' => 'koperasi-dashboard-a-'.$suffix,
        'village_id' => $villageA->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    Cooperative::create([
        'name' => 'Koperasi Dashboard B '.$suffix,
        'slug' => 'koperasi-dashboard-b-'.$suffix,
        'village_id' => $villageB->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $service = app(KdkmpOverviewService::class);

    expect($service->summary($districtA->id)['total'])->toBe(1)
        ->and($service->summary($districtB->id)['total'])->toBe(1);
});

it('menampilkan pilihan filter kecamatan dan triwulan di dashboard pimpinan', function (): void {
    makeDashboardPeriod(2026, 1);
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanDashboard::class)
        ->assertSuccessful()
        ->assertFormFieldExists('district_id', 'filtersForm')
        ->assertFormFieldExists('reporting_period_id', 'filtersForm');
});

it('menghitung coverage monitoring dan membatasi volume usaha sesuai periode', function (): void {
    $suffix = (string) random_int(1000, 9999);
    $period = makeDashboardPeriod(2026, 1, '2026-01-01', '2026-03-31');

    $cooperativeA = Cooperative::create([
        'name' => 'Koperasi Period A '.$suffix,
        'slug' => 'koperasi-period-a-'.$suffix,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $cooperativeB = Cooperative::create([
        'name' => 'Koperasi Period B '.$suffix,
        'slug' => 'koperasi-period-b-'.$suffix,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $cooperativeA->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
    ]);

    $cashier = User::factory()->create(['cooperative_id' => $cooperativeA->id]);
    $store = Store::create([
        'cooperative_id' => $cooperativeA->id,
        'name' => 'Toko Period '.$suffix,
        'slug' => 'toko-period-'.$suffix,
        'is_active' => true,
    ]);
    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperativeA->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    PosTransaction::create([
        'transaction_number' => 'TRX-IN-'.$suffix,
        'store_id' => $store->id,
        'cooperative_id' => $cooperativeA->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => 100000,
        'total_amount' => 100000,
        'transaction_date' => '2026-02-15',
        'status' => 'completed',
    ]);

    PosTransaction::create([
        'transaction_number' => 'TRX-OUT-'.$suffix,
        'store_id' => $store->id,
        'cooperative_id' => $cooperativeA->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => 50000,
        'total_amount' => 50000,
        'transaction_date' => '2026-04-01',
        'status' => 'completed',
    ]);

    $summary = app(KdkmpOverviewService::class)->summary(null, $period);

    expect($summary['period']['label'])->toBe('Triwulan I 2026')
        ->and($summary['monitoring_done'])->toBe(1)
        ->and($summary['monitoring_not_reported'])->toBe(1)
        ->and($summary['business_volume'])->toBe(100000.0)
        ->and($cooperativeB->id)->not->toBeNull();
});

it('menampilkan label periode dan alert belum dimonitor saat filter triwulan dipilih', function (): void {
    $suffix = (string) random_int(1000, 9999);
    $period = makeDashboardPeriod(2026, 2, '2026-04-01', '2026-06-30');

    Cooperative::create([
        'name' => 'Koperasi Alert '.$suffix,
        'slug' => 'koperasi-alert-'.$suffix,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanKdkmpStats::class, [
        'pageFilters' => ['reporting_period_id' => $period->id],
    ])
        ->assertSee('Triwulan II 2026')
        ->assertSee('Monitoring Periode')
        ->assertSee('belum dimonitor');

    Livewire::test(PimpinanAlerts::class, [
        'pageFilters' => ['reporting_period_id' => $period->id],
    ])
        ->assertSee('belum dimonitor pada')
        ->assertSee('Triwulan II 2026');
});

it('resolveDefault memilih periode yang mencakup hari ini', function (): void {
    makeDashboardPeriod(2025, 4, '2025-10-01', '2025-12-31');
    $current = makeDashboardPeriod(
        (int) now()->year,
        (int) ceil(now()->month / 3),
        now()->startOfQuarter()->toDateString(),
        now()->endOfQuarter()->toDateString(),
    );

    expect(ReportingPeriod::resolveDefault()?->is($current))->toBeTrue()
        ->and(ReportingPeriod::optionsForSelect())->toHaveKey($current->id);
});
