<?php

use App\Enums\ConditionClassification;
use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\HealthCategory;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Enums\PerformanceIndicator;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\CooperativeOfficial;
use App\Models\CooperativePerformanceAssessment;
use App\Models\CooperativePerformanceScore;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\ConditionClassificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('memetakan pemakaian sistem ke dimensi kondisi', function (): void {
    $service = app(ConditionClassificationService::class);

    expect($service->fromUsage(SystemUsageLevel::BelumAkun))->toBe(ConditionClassification::Prioritas)
        ->and($service->fromUsage(SystemUsageLevel::AkunBelumPakai))->toBe(ConditionClassification::PerluPembinaan)
        ->and($service->fromUsage(SystemUsageLevel::PakaiSebagian))->toBe(ConditionClassification::Cukup)
        ->and($service->fromUsage(SystemUsageLevel::PakaiAktif))->toBe(ConditionClassification::Baik);
});

it('menggabungkan dimensi dengan worst-wins (overdue mengalahkan usage baik)', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Kondisi Prioritas',
        'slug' => 'koperasi-kondisi-prioritas-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $result = app(ConditionClassificationService::class)->classify(
        $cooperative,
        SystemUsageLevel::PakaiAktif,
        null,
        hasOverdueFinding: true,
        hasOpenFinding: true,
        documentsComplete: true,
    );

    expect($result['classification'])->toBe(ConditionClassification::Prioritas)
        ->and($result['dimensions']['usage'])->toBe(ConditionClassification::Baik)
        ->and($result['dimensions']['follow_up'])->toBe(ConditionClassification::Prioritas);
});

it('menurunkan klasifikasi dari kinerja MVP tidak sehat', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Kondisi MVP',
        'slug' => 'koperasi-kondisi-mvp-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $assessment = CooperativePerformanceAssessment::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'assessed_at' => now()->toDateString(),
        'mvp_score_percent' => 40,
    ]);

    CooperativePerformanceScore::create([
        'assessment_id' => $assessment->id,
        'indicator' => PerformanceIndicator::Roa->value,
        'numerator' => 1,
        'denominator' => 100,
        'ratio_percent' => 1,
        'credit_score' => 4,
        'category' => HealthCategory::TidakSehat->value,
        'sort' => 0,
    ]);

    $assessment->load('scores');

    $result = app(ConditionClassificationService::class)->classify(
        $cooperative,
        SystemUsageLevel::PakaiAktif,
        $assessment,
        hasOverdueFinding: false,
        hasOpenFinding: false,
        documentsComplete: true,
    );

    expect($result['classification'])->toBe(ConditionClassification::Prioritas);
});

it('menghitung sebaran kondisi dan filter id prioritas', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $priority = Cooperative::create([
        'name' => 'Koperasi Prioritas Scope',
        'slug' => 'koperasi-prioritas-scope-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $ok = Cooperative::create([
        'name' => 'Koperasi Baik Scope',
        'slug' => 'koperasi-baik-scope-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $nik = (string) random_int(1000000000, 9999999999);
    CooperativeOfficial::create([
        'cooperative_id' => $ok->id,
        'nik' => $nik,
        'name' => 'Ketua Baik',
        'position' => 'Ketua',
        'board_role' => 'PENGURUS',
    ]);
    Member::create([
        'cooperative_id' => $ok->id,
        'user_id' => User::factory()->create(['cooperative_id' => $ok->id])->id,
        'nik' => $nik,
        'full_name' => 'Ketua Baik',
        'member_number' => 'MB-'.$nik,
        'membership_status' => 'active',
    ]);
    JournalEntry::create([
        'cooperative_id' => $ok->id,
        'journal_date' => now()->toDateString(),
        'description' => 'Jurnal aktif',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $priority->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'follow_up_due_at' => now()->subDays(5)->toDateString(),
    ]);

    CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Temuan overdue',
        'recommendation' => 'Segera',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    $service = app(ConditionClassificationService::class);
    $summary = $service->summary(null, $period);
    $priorityIds = $service->cooperativeIdsFor(ConditionClassification::Prioritas, null, $period);

    expect($summary['counts'][ConditionClassification::Prioritas->value])->toBeGreaterThanOrEqual(1)
        ->and($priorityIds)->toContain($priority->id)
        ->and($priorityIds)->not->toContain($ok->id)
        ->and($summary['open_follow_ups'])->toBeGreaterThanOrEqual(1);
});
