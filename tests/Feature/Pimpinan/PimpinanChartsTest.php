<?php

use App\Enums\CooperativeType;
use App\Enums\MetricSource;
use App\Enums\MonitoringStatus;
use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Pages\Dashboard as PimpinanDashboard;
use App\Filament\Pimpinan\Pages\KkpkkOverview;
use App\Filament\Pimpinan\Pages\MonitoringOverview;
use App\Filament\Pimpinan\Widgets\PimpinanConditionChart;
use App\Filament\Pimpinan\Widgets\PimpinanConditionStats;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryChart;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryStats;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringCoverageChart;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendChart;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativePeriodSnapshot;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\MonitoringOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menyusun deret snapshot multi-periode untuk chart tren', function (): void {
    $period1 = ReportingPeriod::create([
        'year' => 2025,
        'quarter' => 4,
        'start_date' => '2025-10-01',
        'end_date' => '2025-12-31',
        'status' => 'locked',
    ]);
    $period2 = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'locked',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Chart Series',
        'slug' => 'koperasi-chart-series-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    foreach ([$period1, $period2] as $index => $period) {
        CooperativePeriodSnapshot::create([
            'cooperative_id' => $cooperative->id,
            'reporting_period_id' => $period->id,
            'cooperative_status' => 'active',
            'members_count' => 100 + ($index * 20),
            'pengurus_count' => 3,
            'pengawas_count' => 2,
            'linked_officials_count' => 1,
            'business_volume' => 1_000_000 * ($index + 1),
            'business_volume_source' => MetricSource::Manual,
            'assets' => 5_000_000,
            'assets_source' => MetricSource::Manual,
            'capital' => 2_000_000,
            'capital_source' => MetricSource::Manual,
            'system_usage_level' => SystemUsageLevel::BelumAkun,
            'captured_at' => now(),
        ]);
    }

    $series = app(MonitoringOverviewService::class)->metricSeries(null, 6);

    expect($series['period_count'])->toBe(2)
        ->and($series['labels'])->toContain('Triwulan IV 2025')
        ->and($series['labels'])->toContain('Triwulan I 2026')
        ->and($series['series']['members'])->toBe([100, 120]);
});

it('menghitung coverage monitoring per kecamatan untuk chart bar', function (): void {
    $suffix = (string) random_int(1000, 9999);
    $province = Province::create(['code' => substr($suffix, 0, 2), 'name' => 'Prov Chart '.$suffix]);
    $regency = Regency::create(['code' => $suffix, 'name' => 'Kab Chart '.$suffix, 'province_id' => $province->id]);
    $district = District::create(['code' => 'D'.$suffix, 'name' => 'Kec Chart '.$suffix, 'regency_id' => $regency->id]);
    $village = Village::create(['code' => 'V'.$suffix, 'name' => 'Desa Chart '.$suffix, 'district_id' => $district->id]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $done = Cooperative::create([
        'name' => 'Koperasi Chart Done '.$suffix,
        'slug' => 'koperasi-chart-done-'.$suffix,
        'village_id' => $village->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    Cooperative::create([
        'name' => 'Koperasi Chart Belum '.$suffix,
        'slug' => 'koperasi-chart-belum-'.$suffix,
        'village_id' => $village->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $done->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => '2026-05-01',
    ]);

    $rows = app(MonitoringOverviewService::class)->coverageByDistrict($period);
    $row = collect($rows)->firstWhere('district_id', $district->id);

    expect($row)->not->toBeNull()
        ->and($row['total'])->toBe(2)
        ->and($row['done'])->toBe(1)
        ->and($row['percent_done'])->toBe(50.0);
});

it('menampilkan chart widgets di halaman ringkasan monitoring dan kkpkk', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanDashboard::class)
        ->assertSuccessful()
        ->assertSee('Pemetaan 4 warna')
        ->assertSee('Proporsi pemetaan 4 warna')
        ->assertSee('Pemakaian sistem')
        ->assertSee('Intervensi segera')
        ->assertSee('KDKMP dalam klasifikasi ini');

    Livewire::test(PimpinanConditionStats::class)
        ->assertSuccessful()
        ->assertSee('Pemetaan 4 warna')
        ->assertSee('Prioritas')
        ->assertSee('Perlu Pembinaan')
        ->assertSee('Cukup')
        ->assertSee('Baik');

    Livewire::test(PimpinanConditionChart::class)
        ->assertSuccessful()
        ->assertSee('Proporsi pemetaan 4 warna');

    Livewire::test(MonitoringOverview::class, ['reporting_period_id' => $period->id])
        ->assertSuccessful()
        ->assertSee('Cakupan monitoring per kecamatan')
        ->assertSee('Tren vs triwulan sebelumnya')
        ->assertSee('Belum bisa dibandingkan')
        ->assertDontSee('Tren antar triwulan — belum tersedia');

    Livewire::test(PimpinanMonitoringCoverageChart::class, ['reportingPeriodId' => $period->id])
        ->assertSuccessful()
        ->assertSee('Cakupan monitoring per kecamatan');

    Livewire::test(PimpinanMonitoringTrendChart::class)
        ->assertSuccessful()
        ->assertDontSee('Tren antar triwulan');

    Livewire::test(KkpkkOverview::class, ['filters' => ['reporting_period_id' => $period->id]])
        ->assertSuccessful()
        ->assertSee('Sebaran hasil penilaian')
        ->assertSee('Proporsi hasil penilaian')
        ->assertSee('Skor ≥ 80')
        ->assertSee('Tidak Sehat');

    Livewire::test(PimpinanKkpkkCategoryStats::class, ['pageFilters' => ['reporting_period_id' => $period->id]])
        ->assertSuccessful()
        ->assertSee('Sebaran hasil penilaian')
        ->assertSee('Sehat')
        ->assertSee('Cukup Sehat')
        ->assertSee('Kurang Sehat')
        ->assertSee('Tidak Sehat');

    Livewire::test(PimpinanKkpkkCategoryChart::class, ['pageFilters' => ['reporting_period_id' => $period->id]])
        ->assertSuccessful()
        ->assertSee('Proporsi hasil penilaian');
});
