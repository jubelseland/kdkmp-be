<?php

use App\Enums\Quarter;
use App\Enums\ReportingPeriodStatus;
use App\Filament\Resources\ReportingPeriods\Pages\ManageReportingPeriods;
use App\Filament\Resources\ReportingPeriods\ReportingPeriodResource;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\ReportingPeriodService;
use Database\Seeders\ReportingPeriodPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function makeReportingPeriod(int $year, int $quarter, string $status = 'open'): ReportingPeriod
{
    $start = sprintf('%d-%02d-01', $year, ($quarter - 1) * 3 + 1);

    return ReportingPeriod::create([
        'year' => $year,
        'quarter' => $quarter,
        'start_date' => $start,
        'end_date' => now()->parse($start)->addMonths(3)->subDay()->toDateString(),
        'status' => $status,
    ]);
}

it('menolak duplikat tahun+triwulan di level database', function (): void {
    makeReportingPeriod(2026, 1);

    expect(fn () => makeReportingPeriod(2026, 1))->toThrow(QueryException::class);
});

it('meng-cast quarter dan status ke enum dan menghitung label yang benar', function (): void {
    $period = makeReportingPeriod(2026, 2);

    expect($period->quarter)->toBe(Quarter::Q2)
        ->and($period->status)->toBe(ReportingPeriodStatus::Open)
        ->and($period->label())->toBe('Triwulan II 2026')
        ->and($period->isOpen())->toBeTrue()
        ->and($period->isLocked())->toBeFalse();
});

it('scope open dan locked memfilter dengan benar', function (): void {
    makeReportingPeriod(2026, 1, 'open');
    makeReportingPeriod(2026, 2, 'locked');

    expect(ReportingPeriod::query()->open()->count())->toBe(1)
        ->and(ReportingPeriod::query()->locked()->count())->toBe(1);
});

it('scope current menemukan periode yang mencakup hari ini', function (): void {
    $today = now();
    $currentYear = (int) $today->format('Y');
    $currentQuarter = (int) ceil(((int) $today->format('n')) / 3);

    $current = makeReportingPeriod($currentYear, $currentQuarter);

    $found = ReportingPeriod::query()->current()->first();

    expect($found)->not->toBeNull()
        ->and($found->id)->toBe($current->id);
});

it('policy menolak update dan delete untuk periode yang sudah terkunci', function (): void {
    $locked = makeReportingPeriod(2026, 3, 'locked');
    $open = makeReportingPeriod(2026, 4, 'open');

    setPermissionsTeamId(0);
    (new ReportingPeriodPermissionSeeder)->run();
    $role = Role::firstOrCreate(['name' => 'test-reporting-period-manager', 'guard_name' => 'web']);
    $role->givePermissionTo(['Update:ReportingPeriod', 'Delete:ReportingPeriod']);

    $dinas = User::factory()->dinas()->create();
    $dinas->assignRole($role);

    expect($dinas->can('update', $locked))->toBeFalse()
        ->and($dinas->can('delete', $locked))->toBeFalse()
        ->and($dinas->can('update', $open))->toBeTrue()
        ->and($dinas->can('delete', $open))->toBeTrue();
});

it('panel dinas tidak menyediakan input periode manual', function (): void {
    $ops = User::factory()->ops()->create();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($ops);

    expect(ReportingPeriodResource::canCreate())->toBeFalse();

    Livewire::test(ManageReportingPeriods::class)
        ->assertActionDoesNotExist('create');
});

it('membuat periode otomatis sejak awal 2026 sampai triwulan berikutnya tanpa duplikat', function (): void {
    config(['pimpinan.first_period_year' => 2026]);

    $created = app(ReportingPeriodService::class)->generate(Carbon::parse('2026-10-14'));

    expect($created)->toHaveCount(5)
        ->and(ReportingPeriod::query()->count())->toBe(5);

    $q4 = ReportingPeriod::query()->where('year', 2026)->where('quarter', 4)->first();
    $next = ReportingPeriod::query()->where('year', 2027)->where('quarter', 1)->first();

    expect($q4->start_date->toDateString())->toBe('2026-10-01')
        ->and($q4->end_date->toDateString())->toBe('2026-12-31')
        ->and($next->status)->toBe(ReportingPeriodStatus::Open);

    expect(app(ReportingPeriodService::class)->generate(Carbon::parse('2026-10-14')))->toBeEmpty()
        ->and(ReportingPeriod::query()->count())->toBe(5);
});

it('command generate membuat periode dan aman dijalankan ulang', function (): void {
    $this->artisan('pimpinan:generate-reporting-periods')->assertSuccessful();
    $count = ReportingPeriod::query()->count();

    $this->artisan('pimpinan:generate-reporting-periods')->assertSuccessful();

    expect($count)->toBeGreaterThanOrEqual(2)
        ->and(ReportingPeriod::query()->count())->toBe($count);
});

it('mengunci periode setelah masa tenggang lewat dan membiarkan yang belum', function (): void {
    config(['pimpinan.period_lock_grace_days' => 30]);

    $q1 = makeReportingPeriod(2026, 1);
    $q2 = makeReportingPeriod(2026, 2);

    $locked = app(ReportingPeriodService::class)->lockDue(Carbon::parse('2026-05-01'));

    expect($locked->pluck('id')->all())->toBe([$q1->id])
        ->and($q1->fresh()->isLocked())->toBeTrue()
        ->and($q2->fresh()->isOpen())->toBeTrue();
});

it('belum mengunci periode sebelum masa tenggang lewat', function (): void {
    config(['pimpinan.period_lock_grace_days' => 30]);

    $q1 = makeReportingPeriod(2026, 1);

    app(ReportingPeriodService::class)->lockDue(Carbon::parse('2026-04-29'));

    expect($q1->fresh()->isOpen())->toBeTrue();
});

it('menolak akses daftar periode pelaporan untuk user tanpa permission', function (): void {
    $dinas = User::factory()->dinas()->create();

    $this->actingAs($dinas)
        ->get(ReportingPeriodResource::getUrl('index', panel: 'superadmin'))
        ->assertForbidden();
});
