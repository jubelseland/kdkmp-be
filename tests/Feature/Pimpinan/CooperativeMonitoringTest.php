<?php

use App\Enums\CooperativeType;
use App\Enums\MonitoringStatus;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\CooperativeMonitoringPermissionSeeder;
use Database\Seeders\PimpinanRoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function makeMonitoringCooperative(string $slug): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi '.$slug,
        'slug' => $slug,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function makeMonitoringPeriod(int $year, int $quarter): ReportingPeriod
{
    $start = sprintf('%d-%02d-01', $year, ($quarter - 1) * 3 + 1);

    return ReportingPeriod::create([
        'year' => $year,
        'quarter' => $quarter,
        'start_date' => $start,
        'end_date' => now()->parse($start)->addMonths(3)->subDay()->toDateString(),
        'status' => 'open',
    ]);
}

it('menolak duplikat cooperative_id + reporting_period_id', function (): void {
    $cooperative = makeMonitoringCooperative('mon-unique-'.uniqid('', true));
    $period = makeMonitoringPeriod(2026, 1);

    CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
    ]);

    expect(fn () => CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Belum->value,
    ]))->toThrow(QueryException::class);
});

it('pimpinan dengan role pimpinan bisa melihat catatan monitoring KDKMP', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $cooperative = makeMonitoringCooperative('mon-pimpinan-'.uniqid('', true));
    $period = makeMonitoringPeriod(2026, 2);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
    ]);

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    expect($pimpinan->can('viewAny', CooperativeMonitoring::class))->toBeTrue()
        ->and($pimpinan->can('view', $monitoring))->toBeTrue()
        ->and($pimpinan->can('create', CooperativeMonitoring::class))->toBeFalse()
        ->and($pimpinan->can('update', $monitoring))->toBeFalse();

    $this->actingAs($pimpinan)
        ->get(CooperativeResource::getUrl('view', ['record' => $cooperative], panel: 'pimpinan'))
        ->assertOk();
});

it('admin koperasi hanya bisa melihat monitoring miliknya, tidak bisa membuat atau mengubah', function (): void {
    setPermissionsTeamId(0);
    (new CooperativeMonitoringPermissionSeeder)->run();

    $cooperative = makeMonitoringCooperative('mon-admin-'.uniqid('', true));
    $period = makeMonitoringPeriod(2026, 3);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
    ]);

    $role = Role::firstOrCreate(['name' => 'test-monitoring-manager', 'guard_name' => 'web']);
    $role->givePermissionTo([
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
        'Create:CooperativeMonitoring',
        'Update:CooperativeMonitoring',
    ]);

    $otherCooperative = makeMonitoringCooperative('mon-admin-lain-'.uniqid('', true));
    $otherMonitoring = CooperativeMonitoring::create([
        'cooperative_id' => $otherCooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
    ]);

    $admin = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $admin->assignRole($role);

    expect($admin->can('viewAny', CooperativeMonitoring::class))->toBeTrue()
        ->and($admin->can('view', $monitoring))->toBeTrue()
        ->and($admin->can('view', $otherMonitoring))->toBeFalse()
        ->and($admin->can('create', CooperativeMonitoring::class))->toBeFalse()
        ->and($admin->can('update', $monitoring))->toBeFalse();
});

it('dinas dengan permission bisa mengelola monitoring lintas KDKMP', function (): void {
    setPermissionsTeamId(0);
    (new CooperativeMonitoringPermissionSeeder)->run();

    $cooperative = makeMonitoringCooperative('mon-dinas-'.uniqid('', true));
    $period = makeMonitoringPeriod(2026, 4);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Belum->value,
    ]);

    $role = Role::firstOrCreate(['name' => 'test-monitoring-dinas', 'guard_name' => 'web']);
    $role->givePermissionTo([
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
        'Create:CooperativeMonitoring',
        'Update:CooperativeMonitoring',
        'Delete:CooperativeMonitoring',
    ]);

    $dinas = User::factory()->dinas()->create();
    $dinas->assignRole($role);

    expect($dinas->can('viewAny', CooperativeMonitoring::class))->toBeTrue()
        ->and($dinas->can('view', $monitoring))->toBeTrue()
        ->and($dinas->can('update', $monitoring))->toBeTrue()
        ->and($dinas->can('delete', $monitoring))->toBeTrue();
});
