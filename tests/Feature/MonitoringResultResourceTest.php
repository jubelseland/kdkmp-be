<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\RoleAudience;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringResultsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringsRelationManager;
use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Filament\Resources\MonitoringResults\Pages\ListMonitoringResults;
use App\Filament\Resources\MonitoringResults\Pages\ViewMonitoringResult;
use App\Filament\Resources\MonitoringResults\RelationManagers\FindingsRelationManager;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\Permission;
use App\Models\ReportingPeriod;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Database\Seeders\CooperativeMonitoringPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function monitoringResultCooperative(string $name): Cooperative
{
    return Cooperative::create([
        'name' => $name,
        'slug' => str($name)->slug().'-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function monitoringResultFor(Cooperative $cooperative, ReportingPeriod $period, ?string $visitDate = '2026-08-10'): CooperativeMonitoring
{
    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'visit_date' => $visitDate,
        'lhp_date' => $visitDate,
        'follow_up_due_at' => $visitDate === null ? null : CooperativeMonitoring::computeFollowUpDueAt($visitDate)?->toDateString(),
    ]);

    $monitoring->findings()->createMany([
        [
            'aspect' => MonitoringAspect::TataKelola->value,
            'finding' => 'Temuan untuk '.$cooperative->name,
            'recommendation' => 'Rekomendasi untuk '.$cooperative->name,
            'status' => FollowUpStatus::Open->value,
            'sort' => 0,
        ],
        [
            'aspect' => MonitoringAspect::KinerjaKeuangan->value,
            'finding' => 'Temuan keuangan '.$cooperative->name,
            'recommendation' => 'Perbaiki pencatatan',
            'status' => FollowUpStatus::Done->value,
            'sort' => 1,
        ],
    ]);

    return $monitoring;
}

/**
 * @param  list<string>  $permissions
 */
function monitoringResultUser(Cooperative $cooperative, array $permissions = ['ViewAny:CooperativeMonitoring', 'View:CooperativeMonitoring']): User
{
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
    (new CooperativeMonitoringPermissionSeeder)->run();

    $role = Role::findOrCreate('Ketua Koperasi', 'web', RoleAudience::Cooperative);
    $role->syncPermissions($permissions);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    setPermissionsTeamId($cooperative->id);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    return $user;
}

beforeEach(function (): void {
    $this->period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);
});

it('koperasi melihat hasil monitoring miliknya sendiri saja', function (): void {
    $own = monitoringResultCooperative('KDKMP Sendiri');
    $other = monitoringResultCooperative('KDKMP Lain');

    $ownMonitoring = monitoringResultFor($own, $this->period);
    $otherMonitoring = monitoringResultFor($other, $this->period);

    $this->actingAs(monitoringResultUser($own));

    Livewire::test(ListMonitoringResults::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$ownMonitoring])
        ->assertCanNotSeeTableRecords([$otherMonitoring])
        ->assertTableColumnStateSet('findings_count', 2, $ownMonitoring)
        ->assertTableColumnStateSet('open_findings_count', 1, $ownMonitoring);
});

it('catatan monitoring yang belum dikunjungi tidak ditampilkan ke koperasi', function (): void {
    $own = monitoringResultCooperative('KDKMP Belum Kunjungan');
    $notVisited = monitoringResultFor($own, $this->period, visitDate: null);

    $this->actingAs(monitoringResultUser($own));

    Livewire::test(ListMonitoringResults::class)
        ->assertCanNotSeeTableRecords([$notVisited]);
});

it('koperasi membuka detail lengkap monitoringnya', function (): void {
    // Masih di dalam tenggat 90 hari sejak kunjungan 10 Agustus, agar temuan terbuka tidak berstatus Terlambat.
    $this->travelTo('2026-08-15 08:00:00');

    $own = monitoringResultCooperative('KDKMP Detail');
    $monitoring = monitoringResultFor($own, $this->period);

    $this->actingAs(monitoringResultUser($own));

    $this->get(MonitoringResultResource::getUrl('view', ['record' => $monitoring], tenant: $own))
        ->assertOk()
        ->assertSee('Hasil Monitoring Triwulan III 2026')
        ->assertSee('Berita Acara')
        ->assertDontSee('Ubah');

    // Temuan tampil di tabel tersendiri (dimuat terpisah dari HTML halaman).
    Livewire::test(FindingsRelationManager::class, [
        'ownerRecord' => $monitoring,
        'pageClass' => ViewMonitoringResult::class,
    ])
        ->assertSuccessful()
        ->assertSee('Temuan untuk KDKMP Detail')
        ->assertSee('Rekomendasi untuk KDKMP Detail')
        ->assertSee('Belum selesai')
        ->assertSee('Selesai');
});

it('koperasi tidak bisa membuka monitoring koperasi lain lewat URL', function (): void {
    $own = monitoringResultCooperative('KDKMP Penyusup');
    $other = monitoringResultCooperative('KDKMP Target');
    $otherMonitoring = monitoringResultFor($other, $this->period);

    $this->actingAs(monitoringResultUser($own));

    $this->get(MonitoringResultResource::getUrl('view', ['record' => $otherMonitoring], tenant: $own))
        ->assertNotFound();
});

it('role koperasi tanpa permission tidak bisa membuka menu hasil monitoring', function (): void {
    $own = monitoringResultCooperative('KDKMP Kasir');
    monitoringResultFor($own, $this->period);

    $this->actingAs(monitoringResultUser($own, permissions: []));

    expect(MonitoringResultResource::canAccess())->toBeFalse();

    $this->get(MonitoringResultResource::getUrl('index', tenant: $own))
        ->assertForbidden();
});

it('koperasi tetap tidak bisa mengubah monitoring dan tab monitoring di profil tersembunyi', function (): void {
    $own = monitoringResultCooperative('KDKMP Hanya Lihat');
    $monitoring = monitoringResultFor($own, $this->period);

    $user = monitoringResultUser($own, permissions: [
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
        'Update:CooperativeMonitoring',
        'Delete:CooperativeMonitoring',
    ]);
    $this->actingAs($user);

    expect($user->can('view', $monitoring))->toBeTrue()
        ->and($user->can('update', $monitoring))->toBeFalse()
        ->and($user->can('delete', $monitoring))->toBeFalse()
        ->and(MonitoringResultResource::canEdit($monitoring))->toBeFalse()
        ->and(MonitoringsRelationManager::canViewForRecord($own, ViewCooperative::class))->toBeFalse();
});

it('menampilkan hasil monitoring sebagai tab di profil koperasi', function (): void {
    $own = monitoringResultCooperative('KDKMP Tab');
    $monitoring = monitoringResultFor($own, $this->period);
    $notVisited = monitoringResultFor($own, ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]), visitDate: null);

    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
    foreach (['ViewAny:Cooperative', 'View:Cooperative'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $this->actingAs(monitoringResultUser($own, permissions: [
        'ViewAny:Cooperative',
        'View:Cooperative',
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
    ]));

    $tabUrl = CooperativeResource::getUrl('view', [
        'record' => $own,
        'relation' => MonitoringResultsRelationManager::KEY,
    ], tenant: $own);

    expect(MonitoringResultResource::shouldRegisterNavigation())->toBeFalse()
        ->and(MonitoringResultResource::profileTabUrl())->toBe($tabUrl)
        ->and(MonitoringResultsRelationManager::canViewForRecord($own, ViewCooperative::class))->toBeTrue();

    Livewire::test(MonitoringResultsRelationManager::class, [
        'ownerRecord' => $own,
        'pageClass' => ViewCooperative::class,
    ])
        ->assertCanSeeTableRecords([$monitoring])
        ->assertCanNotSeeTableRecords([$notVisited]);

    Livewire::test(ListMonitoringResults::class)->assertRedirect($tabUrl);
});

it('tetap menyediakan menu hasil monitoring bila profil koperasi tidak bisa dibuka', function (): void {
    $own = monitoringResultCooperative('KDKMP Tanpa Profil');

    $this->actingAs(monitoringResultUser($own));

    expect(MonitoringResultResource::shouldRegisterNavigation())->toBeTrue()
        ->and(MonitoringResultsRelationManager::canViewForRecord($own, ViewCooperative::class))->toBeFalse();
});
