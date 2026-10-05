<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpDisplayStatus;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\ReportingPeriod;
use App\Services\Pimpinan\PembinaanOverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('menghitung overdue hanya untuk rekomendasi open yang lewat jatuh tempo', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Follow Up',
        'slug' => 'koperasi-follow-up-'.uniqid(),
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
        'finding' => 'Temuan A',
        'recommendation' => 'Perbaiki A',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    $done = CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::Permodalan->value,
        'finding' => 'Temuan B',
        'recommendation' => 'Perbaiki B',
        'status' => FollowUpStatus::Done->value,
        'completed_at' => now()->toDateString(),
        'sort' => 1,
    ]);

    expect($overdue->displayStatus($monitoring->follow_up_due_at))->toBe(FollowUpDisplayStatus::Overdue)
        ->and($done->displayStatus($monitoring->follow_up_due_at))->toBe(FollowUpDisplayStatus::Done)
        ->and($done->fresh()->completed_at)->not->toBeNull();

    $summary = app(PembinaanOverviewService::class)->summary($period);

    expect($summary['findings_total'])->toBe(2)
        ->and($summary['overdue'])->toBe(1)
        ->and($summary['done'])->toBe(1)
        ->and($summary['open'])->toBe(0);
});

it('menandai open (bukan overdue) jika masih dalam masa tindak lanjut', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Follow Up Open',
        'slug' => 'koperasi-follow-up-open-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'lhp_date' => now()->toDateString(),
        'follow_up_due_at' => now()->addDays(80)->toDateString(),
    ]);

    $finding = CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::KinerjaKeuangan->value,
        'finding' => 'Omset belum tercatat',
        'recommendation' => 'Catat harian',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    expect($finding->displayStatus($monitoring->follow_up_due_at))->toBe(FollowUpDisplayStatus::Open);

    $summary = app(PembinaanOverviewService::class)->summary($period);

    expect($summary['open'])->toBe(1)
        ->and($summary['overdue'])->toBe(0)
        ->and($summary['due_soon'])->toBe(0);
});

it('mengosongkan completed_at saat status dikembalikan ke open', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Follow Up Reset',
        'slug' => 'koperasi-follow-up-reset-'.uniqid(),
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

    $finding = CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::ProfilRisiko->value,
        'finding' => 'Risiko kredit',
        'recommendation' => 'Perketat SOP',
        'status' => FollowUpStatus::Done->value,
        'completed_at' => now()->toDateString(),
        'sort' => 0,
    ]);

    $finding->update(['status' => FollowUpStatus::Open->value]);

    expect($finding->fresh())
        ->status->toBe(FollowUpStatus::Open)
        ->completed_at->toBeNull()
        ->completed_by->toBeNull();
});
