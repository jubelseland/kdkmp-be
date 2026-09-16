<?php

use App\Enums\CooperativeType;
use App\Enums\HealthCategory;
use App\Enums\PerformanceIndicator;
use App\Filament\Pimpinan\Pages\KkpkkOverview;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\RelationManagers\PerformanceAssessmentsRelationManager;
use App\Models\Cooperative;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KkpkkOverviewService;
use App\Services\Pimpinan\PerformanceAssessmentService;
use App\Services\Pimpinan\PerformanceIndicatorScoringService;
use Database\Seeders\PembinaRoleSeeder;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menghitung nilai kredit ROA dan BOPO sesuai ambang KKHP', function (): void {
    $scoring = app(PerformanceIndicatorScoringService::class);

    $roa = $scoring->score(PerformanceIndicator::Roa, 700_000, 10_000_000);
    expect($roa['ratio_percent'])->toBe(7.0)
        ->and($roa['credit_score'])->toBe(1)
        ->and($roa['category'])->toBe(HealthCategory::Sehat);

    $bopo = $scoring->score(PerformanceIndicator::Bopo, 850_000, 1_000_000);
    expect($bopo['ratio_percent'])->toBe(85.0)
        ->and($bopo['credit_score'])->toBe(2)
        ->and($bopo['category'])->toBe(HealthCategory::CukupSehat);
});

it('menyimpan penilaian 6 indikator dan menghitung skor MVP', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Kinerja MVP',
        'slug' => 'koperasi-kinerja-mvp-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $inputs = [];
    foreach (PerformanceIndicator::cases() as $indicator) {
        $inputs[$indicator->value] = [
            'numerator' => 1_000_000,
            'denominator' => 10_000_000,
        ];
    }

    $assessment = app(PerformanceAssessmentService::class)->save(
        $cooperative,
        $period,
        $inputs,
        assessedBy: null,
    );

    expect($assessment->scores)->toHaveCount(6)
        ->and((float) $assessment->mvp_score_percent)->toBeGreaterThan(0)
        ->and($assessment->scores->first()?->indicator)->toBeInstanceOf(PerformanceIndicator::class);

    $summary = app(KkpkkOverviewService::class)->mvpSummary($period);
    expect($summary['assessed_cooperatives'])->toBe(1)
        ->and($summary['average_mvp_score'])->not->toBeNull();
});

it('pembina bisa membuat penilaian lewat relation manager', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Form Kinerja',
        'slug' => 'koperasi-form-kinerja-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    $indicators = [];
    foreach (PerformanceIndicator::cases() as $indicator) {
        $indicators[$indicator->value] = [
            'numerator' => 2_000_000,
            'denominator' => 5_000_000,
        ];
    }

    Livewire::test(PerformanceAssessmentsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->callTableAction('create', data: [
            'reporting_period_id' => $period->id,
            'assessed_at' => '2026-05-20',
            'notes' => 'Penilaian triwulan II',
            'indicators' => $indicators,
        ])
        ->assertHasNoTableActionErrors();

    expect($cooperative->performanceAssessments()->count())->toBe(1)
        ->and($cooperative->performanceAssessments()->first()?->scores()->count())->toBe(6);
});

it('menampilkan halaman kkpkk mvp untuk pimpinan', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(KkpkkOverview::class)
        ->assertSuccessful()
        ->assertSee('Indikator Kinerja KDKMP')
        ->assertSee('Enam indikator kinerja')
        ->assertSee('Rentabilitas Aset');
});
