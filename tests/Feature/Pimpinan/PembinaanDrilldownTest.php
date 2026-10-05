<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Filament\Pimpinan\Pages\PembinaanOverview;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\PembinaanOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('memfilter daftar rekomendasi berdasarkan status tampilan overdue', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Drill Pembinaan',
        'slug' => 'koperasi-drill-pembinaan-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'lhp_date' => now()->subDays(100)->toDateString(),
        'follow_up_due_at' => now()->subDays(10)->toDateString(),
    ]);

    $overdue = CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Temuan terlambat',
        'recommendation' => 'Segera tindak lanjuti',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    $done = CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::Permodalan->value,
        'finding' => 'Temuan selesai',
        'recommendation' => 'Sudah diperbaiki',
        'status' => FollowUpStatus::Done->value,
        'completed_at' => now()->toDateString(),
        'sort' => 1,
    ]);

    $service = app(PembinaanOverviewService::class);
    $overdueIds = $service->applyDisplayStatusFilter(
        $service->findingsQuery($period),
        'overdue',
    )->pluck('id');

    expect($overdueIds)->toContain($overdue->id)
        ->and($overdueIds)->not->toContain($done->id);
});

it('menampilkan daftar rekomendasi dan filter kartu di halaman pembinaan', function (): void {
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
        'name' => 'Koperasi Page Pembinaan',
        'slug' => 'koperasi-page-pembinaan-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'follow_up_due_at' => now()->addDays(30)->toDateString(),
    ]);

    CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::KinerjaKeuangan->value,
        'finding' => 'Pembukuan belum rapi',
        'recommendation' => 'Perbaiki jurnal harian',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PembinaanOverview::class, ['reporting_period_id' => $period->id])
        ->assertSuccessful()
        ->assertSee('Daftar rekomendasi')
        ->assertSee('Koperasi Page Pembinaan')
        ->assertSee('Perbaiki jurnal harian')
        ->assertCanSeeTableRecords(
            CooperativeMonitoringFinding::query()
                ->where('cooperative_monitoring_id', $monitoring->id)
                ->get(),
        )
        ->call('filterByDisplayStatus', 'open')
        ->assertCanSeeTableRecords(
            CooperativeMonitoringFinding::query()
                ->where('cooperative_monitoring_id', $monitoring->id)
                ->get(),
        )
        ->call('filterByAspect', MonitoringAspect::TataKelola->value)
        ->assertCanNotSeeTableRecords(
            CooperativeMonitoringFinding::query()
                ->where('cooperative_monitoring_id', $monitoring->id)
                ->get(),
        )
        ->call('resetFindingFilters')
        ->assertCanSeeTableRecords(
            CooperativeMonitoringFinding::query()
                ->where('cooperative_monitoring_id', $monitoring->id)
                ->get(),
        );
});
