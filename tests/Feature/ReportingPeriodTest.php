<?php

use App\Enums\Quarter;
use App\Enums\ReportingPeriodStatus;
use App\Filament\Resources\ReportingPeriods\Pages\ManageReportingPeriods;
use App\Filament\Resources\ReportingPeriods\ReportingPeriodResource;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\ReportingPeriodPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

it('ops bisa menambah periode pelaporan lewat panel dinas', function (): void {
    $ops = User::factory()->ops()->create();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($ops);

    Livewire::test(ManageReportingPeriods::class)
        ->callAction('create', data: [
            'year' => 2027,
            'quarter' => Quarter::Q1->value,
            'start_date' => '2027-01-01',
            'end_date' => '2027-03-31',
            'status' => ReportingPeriodStatus::Open->value,
        ])
        ->assertHasNoActionErrors();

    expect(ReportingPeriod::query()->where('year', 2027)->where('quarter', Quarter::Q1->value)->exists())->toBeTrue();
});

it('menolak akses daftar periode pelaporan untuk user tanpa permission', function (): void {
    $dinas = User::factory()->dinas()->create();

    $this->actingAs($dinas)
        ->get(ReportingPeriodResource::getUrl('index', panel: 'superadmin'))
        ->assertForbidden();
});
