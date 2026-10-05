<?php

use App\Enums\CooperativeType;
use App\Enums\MetricSource;
use App\Enums\MonitoringStatus;
use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Pages\MonitoringOverview;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativePeriodSnapshot;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\MonitoringOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menghitung coverage monitoring per periode', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $done = Cooperative::create([
        'name' => 'Koperasi Sudah Mon',
        'slug' => 'koperasi-sudah-mon-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    Cooperative::create([
        'name' => 'Koperasi Belum Mon',
        'slug' => 'koperasi-belum-mon-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $done->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => '2026-02-10',
        'monev_team' => [
            ['name' => 'Tim Monev'],
        ],
    ]);

    $summary = app(MonitoringOverviewService::class)->summary($period);

    expect($summary['total'])->toBeGreaterThanOrEqual(2)
        ->and($summary['done'])->toBeGreaterThanOrEqual(1)
        ->and($summary['not_reported'])->toBeGreaterThanOrEqual(1)
        ->and($summary['period']['label'])->toBe('Triwulan I 2026')
        ->and($summary['percent_done'])->toBeGreaterThan(0);
});

it('menolak akses halaman monitoring tanpa permission', function (): void {
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    $this->get(MonitoringOverview::getUrl(panel: 'pimpinan'))
        ->assertForbidden();
});

it('menampilkan halaman monitoring untuk pimpinan dengan role', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Page Mon',
        'slug' => 'koperasi-page-mon-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => '2026-05-01',
        'monev_team' => [
            ['name' => 'Petugas A'],
        ],
    ]);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(MonitoringOverview::class, [
        'reporting_period_id' => $period->id,
    ])
        ->assertSuccessful()
        ->assertSee('Monitoring Kinerja KDKMP')
        ->assertSee('Triwulan II 2026')
        ->assertSee('Sudah dimonitor')
        ->assertSee('Belum dimonitor')
        ->assertCanSeeTableRecords([$cooperative])
        ->assertSee('Petugas A');
});

it('memfilter tabel monitoring ke yang belum dimonitor', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    $reported = Cooperative::create([
        'name' => 'Koperasi Reported',
        'slug' => 'koperasi-reported-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $pending = Cooperative::create([
        'name' => 'Koperasi Pending',
        'slug' => 'koperasi-pending-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $reported->id,
        'reporting_period_id' => $period->id,
        'visit_date' => '2026-08-01',
        'monev_team' => [
            ['name' => 'Petugas Reported'],
        ],
    ]);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(MonitoringOverview::class, [
        'reporting_period_id' => $period->id,
    ])
        ->filterTable('monitoring_status', ['status' => 'belum'])
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$reported]);
});

it('menghitung tren antar periode dari snapshot', function (): void {
    $previous = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'locked',
    ]);

    $current = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'locked',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Tren Snapshot',
        'slug' => 'koperasi-tren-snapshot-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativePeriodSnapshot::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $previous->id,
        'cooperative_status' => 'active',
        'members_count' => 100,
        'pengurus_count' => 5,
        'pengawas_count' => 3,
        'linked_officials_count' => 2,
        'business_volume' => 1000000,
        'business_volume_source' => MetricSource::Manual,
        'assets' => 5000000,
        'assets_source' => MetricSource::Manual,
        'capital' => 2000000,
        'capital_source' => MetricSource::Manual,
        'system_usage_level' => SystemUsageLevel::BelumAkun,
        'captured_at' => now(),
    ]);

    CooperativePeriodSnapshot::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $current->id,
        'cooperative_status' => 'active',
        'members_count' => 120,
        'pengurus_count' => 5,
        'pengawas_count' => 3,
        'linked_officials_count' => 2,
        'business_volume' => 1500000,
        'business_volume_source' => MetricSource::Manual,
        'assets' => 4500000,
        'assets_source' => MetricSource::Manual,
        'capital' => 2000000,
        'capital_source' => MetricSource::Manual,
        'system_usage_level' => SystemUsageLevel::BelumAkun,
        'captured_at' => now(),
    ]);

    $trends = app(MonitoringOverviewService::class)->trends($current);

    expect($trends['available'])->toBeTrue()
        ->and($trends['previous_period']['label'])->toBe('Triwulan I 2026')
        ->and($trends['metrics'])->toHaveCount(4);

    $byKey = collect($trends['metrics'])->keyBy('key');

    expect($byKey['members']['delta'])->toBe(20)
        ->and($byKey['members']['direction'])->toBe('up')
        ->and($byKey['business_volume']['delta'])->toBe(500000.0)
        ->and($byKey['assets']['direction'])->toBe('down')
        ->and($byKey['capital']['direction'])->toBe('flat');
});

it('menandai tren tidak tersedia jika snapshot periode berjalan belum ada', function (): void {
    $previous = ReportingPeriod::create([
        'year' => 2025,
        'quarter' => 4,
        'start_date' => '2025-10-01',
        'end_date' => '2025-12-31',
        'status' => 'locked',
    ]);

    $current = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Tren Missing',
        'slug' => 'koperasi-tren-missing-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativePeriodSnapshot::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $previous->id,
        'cooperative_status' => 'active',
        'members_count' => 10,
        'pengurus_count' => 1,
        'pengawas_count' => 1,
        'linked_officials_count' => 0,
        'business_volume' => 100,
        'business_volume_source' => MetricSource::System,
        'assets' => null,
        'assets_source' => MetricSource::Unavailable,
        'capital' => null,
        'capital_source' => MetricSource::Unavailable,
        'system_usage_level' => SystemUsageLevel::BelumAkun,
        'captured_at' => now(),
    ]);

    $trends = app(MonitoringOverviewService::class)->trends($current);

    expect($trends['available'])->toBeFalse()
        ->and($trends['reason'])->toBe('current_missing');
});
