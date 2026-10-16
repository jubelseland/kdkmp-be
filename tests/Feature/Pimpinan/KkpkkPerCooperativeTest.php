<?php

use App\Enums\CooperativeType;
use App\Enums\HealthCategory;
use App\Enums\PerformanceIndicator;
use App\Filament\Pimpinan\Pages\KkpkkOverview;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryStats;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkIndicatorDistribution;
use App\Models\Cooperative;
use App\Models\CooperativePerformanceAssessment;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\KkpkkOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function kkpkkVillage(string $name, string $districtCode): Village
{
    $province = Province::firstOrCreate(['code' => '36'], ['name' => 'Banten']);
    $regency = Regency::firstOrCreate(['code' => '3603'], ['name' => 'Kab. Tangerang', 'province_id' => $province->id]);
    $district = District::create(['code' => $districtCode, 'name' => $name, 'regency_id' => $regency->id]);

    return Village::create(['code' => $districtCode.'001', 'name' => 'Desa '.$name, 'district_id' => $district->id]);
}

function kkpkkPeriod(int $quarter): ReportingPeriod
{
    $start = sprintf('2026-%02d-01', ($quarter - 1) * 3 + 1);

    return ReportingPeriod::create([
        'year' => 2026,
        'quarter' => $quarter,
        'start_date' => $start,
        'end_date' => now()->parse($start)->addMonths(3)->subDay()->toDateString(),
        'status' => 'open',
    ]);
}

/**
 * @param  array<string, int>  $credits  nilai kredit per indikator (1 = Sehat … 4 = Tidak Sehat)
 */
function kkpkkAssess(Cooperative $cooperative, ReportingPeriod $period, array $credits, string $assessedAt = '2026-08-01'): CooperativePerformanceAssessment
{
    $assessment = CooperativePerformanceAssessment::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'assessed_at' => $assessedAt,
        'mvp_score_percent' => round(collect($credits)->avg(fn (int $credit): float => ((5 - $credit) / 4) * 100), 2),
    ]);

    foreach (PerformanceIndicator::cases() as $indicator) {
        $credit = $credits[$indicator->value];

        $assessment->scores()->create([
            'indicator' => $indicator->value,
            'numerator' => 1,
            'denominator' => 1,
            'ratio_percent' => 100,
            'credit_score' => $credit,
            'category' => HealthCategory::fromCredit($credit)->value,
            'metric_source' => 'manual',
            'sort' => $indicator->sort(),
        ]);
    }

    return $assessment;
}

/**
 * @return array<string, int>
 */
function kkpkkCredits(int $default, array $overrides = []): array
{
    $credits = [];

    foreach (PerformanceIndicator::cases() as $indicator) {
        $credits[$indicator->value] = $overrides[$indicator->value] ?? $default;
    }

    return $credits;
}

/**
 * A (Kec Barat): 4 Sehat + BOPO & Kas/Bank Tidak Sehat → skor 75 (Cukup Sehat) — kasus layar dinas.
 * B (Kec Timur): semua Sehat → 100. C (Kec Timur): semua Tidak Sehat → 25.
 *
 * @return array{period: ReportingPeriod, a: CooperativePerformanceAssessment, b: CooperativePerformanceAssessment, c: CooperativePerformanceAssessment, barat: Village, timur: Village}
 */
function kkpkkFixture(): array
{
    $period = kkpkkPeriod(3);
    $barat = kkpkkVillage('Kec Barat', '3603010');
    $timur = kkpkkVillage('Kec Timur', '3603020');

    $make = fn (string $name, Village $village): Cooperative => Cooperative::create([
        'name' => $name,
        'slug' => str($name)->slug().'-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
        'village_id' => $village->id,
    ]);

    return [
        'period' => $period,
        'barat' => $barat,
        'timur' => $timur,
        'a' => kkpkkAssess($make('KDKMP Alfa', $barat), $period, kkpkkCredits(1, [
            PerformanceIndicator::Bopo->value => 4,
            PerformanceIndicator::CashToCurrentLiabilities->value => 4,
        ])),
        'b' => kkpkkAssess($make('KDKMP Bravo', $timur), $period, kkpkkCredits(1)),
        'c' => kkpkkAssess($make('KDKMP Charlie', $timur), $period, kkpkkCredits(4)),
    ];
}

it('menentukan kategori KDKMP dari skor gabungan sesuai ambang', function (float $score, HealthCategory $expected): void {
    expect(HealthCategory::fromScorePercent($score))->toBe($expected);
})->with([
    [100.0, HealthCategory::Sehat],
    [80.0, HealthCategory::Sehat],
    [79.99, HealthCategory::CukupSehat],
    [66.0, HealthCategory::CukupSehat],
    [65.99, HealthCategory::KurangSehat],
    [51.0, HealthCategory::KurangSehat],
    [50.99, HealthCategory::TidakSehat],
    [25.0, HealthCategory::TidakSehat],
]);

it('menghitung sebaran per KDKMP sehingga totalnya sama dengan KDKMP dinilai', function (): void {
    ['period' => $period] = kkpkkFixture();

    $summary = app(KkpkkOverviewService::class)->mvpSummary($period);
    $counts = collect($summary['category_counts'])->map(fn (array $row): int => $row['count']);

    expect($summary['assessed_cooperatives'])->toBe(3)
        ->and($counts->sum())->toBe(3)
        ->and($counts->all())->toBe([
            'sehat' => 1,
            'cukup_sehat' => 1,
            'kurang_sehat' => 0,
            'tidak_sehat' => 1,
        ])
        ->and($summary['average_mvp_score'])->toBe(66.7);
});

it('mencatat indikator Tidak Sehat walau kategori KDKMP Cukup Sehat', function (): void {
    ['period' => $period, 'a' => $a] = kkpkkFixture();

    $row = app(KkpkkOverviewService::class)->assessmentRows($period)->get($a->id);

    expect($row['score'])->toBe(75.0)
        ->and($row['category'])->toBe(HealthCategory::CukupSehat)
        ->and($row['weak_indicators'])->toBe(['BOPO', 'Kas/Bank']);
});

it('memfilter ringkasan berdasarkan kecamatan dan koperasi', function (): void {
    ['period' => $period, 'a' => $a, 'timur' => $timur] = kkpkkFixture();
    $service = app(KkpkkOverviewService::class);

    $byDistrict = $service->mvpSummary($period, $timur->district_id);
    $byCooperative = $service->mvpSummary($period, cooperativeId: $a->cooperative_id);

    expect($byDistrict['assessed_cooperatives'])->toBe(2)
        ->and($byDistrict['category_counts']['sehat']['count'])->toBe(1)
        ->and($byDistrict['category_counts']['tidak_sehat']['count'])->toBe(1)
        ->and($byCooperative['assessed_cooperatives'])->toBe(1)
        ->and($byCooperative['category_counts']['cukup_sehat']['count'])->toBe(1);
});

it('dengan filter indikator, kategori KDKMP mengikuti indikator itu saja', function (): void {
    ['period' => $period, 'a' => $a, 'b' => $b] = kkpkkFixture();
    $service = app(KkpkkOverviewService::class);

    $rows = $service->assessmentRows($period, indicator: PerformanceIndicator::Bopo);
    $summary = $service->mvpSummary($period, indicator: PerformanceIndicator::Bopo);
    $distribution = $service->indicatorDistribution($period, indicator: PerformanceIndicator::Bopo);

    // A skor gabungan Cukup Sehat, tapi BOPO-nya kredit 4 → Tidak Sehat.
    expect($rows[$a->id]['score'])->toBe(25.0)
        ->and($rows[$a->id]['category'])->toBe(HealthCategory::TidakSehat)
        ->and($rows[$a->id]['indicator_categories'])->toBe(['bopo' => HealthCategory::TidakSehat])
        ->and($rows[$b->id]['category'])->toBe(HealthCategory::Sehat)
        ->and($summary['category_counts']['sehat']['count'])->toBe(1)
        ->and($summary['category_counts']['tidak_sehat']['count'])->toBe(2)
        ->and($distribution)->toHaveCount(1)
        ->and($distribution[0]['indicator'])->toBe(PerformanceIndicator::Bopo)
        ->and($distribution[0]['counts'])->toBe([
            'sehat' => 1,
            'cukup_sehat' => 0,
            'kurang_sehat' => 0,
            'tidak_sehat' => 2,
        ]);
});

it('indikator kredit 3 tetap Kurang Sehat walau skornya 50%', function (): void {
    ['period' => $period, 'barat' => $barat] = kkpkkFixture();

    $cooperative = Cooperative::create([
        'name' => 'KDKMP Delta',
        'slug' => 'kdkmp-delta-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
        'village_id' => $barat->id,
    ]);
    $assessment = kkpkkAssess($cooperative, $period, kkpkkCredits(1, [PerformanceIndicator::Roe->value => 3]));

    $row = app(KkpkkOverviewService::class)
        ->assessmentRows($period, indicator: PerformanceIndicator::Roe)
        ->get($assessment->id);

    expect($row['score'])->toBe(50.0)
        ->and($row['category'])->toBe(HealthCategory::KurangSehat);
});

it('tanpa periode memakai penilaian terbaru tiap KDKMP', function (): void {
    ['a' => $a] = kkpkkFixture();

    $earlier = kkpkkPeriod(2);
    kkpkkAssess($a->cooperative, $earlier, kkpkkCredits(4), assessedAt: '2026-05-01');

    $summary = app(KkpkkOverviewService::class)->mvpSummary();

    expect($summary['assessed_cooperatives'])->toBe(3)
        ->and(app(KkpkkOverviewService::class)->assessmentRows()->has($a->id))->toBeTrue();
});

it('halaman KKPKK menampilkan tabel per KDKMP dan menyaring lewat kartu kategori dan indikator', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    ['period' => $period, 'a' => $a, 'b' => $b, 'c' => $c] = kkpkkFixture();

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    Livewire::test(KkpkkOverview::class, ['filters' => ['reporting_period_id' => $period->id]])
        ->assertSuccessful()
        ->assertSee('Hasil penilaian per KDKMP')
        ->assertCanSeeTableRecords([$a, $b, $c])
        ->assertTableColumnStateSet('category', 'Cukup Sehat', $a)
        ->assertTableColumnStateSet('score', '75,0%', $a)
        ->assertTableColumnStateSet('weak_indicators', '2 indikator Tidak Sehat', $a)
        ->assertTableColumnStateSet('indicator_bopo', 'Tidak Sehat', $a)
        ->call('filterByCategory', 'cukup_sehat')
        ->assertCanSeeTableRecords([$a])
        ->assertCanNotSeeTableRecords([$b, $c])
        ->call('filterByCategory', null)
        ->assertCanSeeTableRecords([$a, $b, $c])
        ->set('filters.indicator', PerformanceIndicator::Bopo->value)
        ->assertTableColumnStateSet('category', 'Tidak Sehat', $a)
        ->assertTableColumnStateSet('score', '25,0%', $a)
        ->assertTableColumnVisible('indicator_bopo')
        ->assertTableColumnHidden('indicator_roa');
});

it('widget kartu dan tabel per indikator mengikuti filter halaman', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    ['period' => $period, 'barat' => $barat] = kkpkkFixture();

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    Livewire::test(PimpinanKkpkkCategoryStats::class, ['pageFilters' => [
        'reporting_period_id' => $period->id,
        'district_id' => $barat->district_id,
    ]])
        ->assertSuccessful()
        ->assertSee('1 KDKMP dinilai')
        ->assertSee('Skor 66–79');

    Livewire::test(PimpinanKkpkkIndicatorDistribution::class, ['pageFilters' => [
        'reporting_period_id' => $period->id,
        'indicator' => PerformanceIndicator::Bopo->value,
    ]])
        ->assertSuccessful()
        ->assertSee('Sebaran per indikator')
        ->assertSee(PerformanceIndicator::Bopo->label())
        ->assertDontSee(PerformanceIndicator::Roa->label());
});
