<?php

use App\Enums\CooperativeType;
use App\Enums\HealthCategory;
use App\Enums\PerformanceIndicator;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanPriorities;
use App\Models\Cooperative;
use App\Models\CooperativePerformanceAssessment;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KkpkkOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    // Tanpa akun pengurus → otomatis masuk Prioritas di klasifikasi 4 warna.
    $this->cooperative = Cooperative::create([
        'name' => 'KDKMP Antrian',
        'slug' => 'kdkmp-antrian-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
});

/**
 * ROA, ROE, Kemandirian, Current Ratio Sehat; BOPO & Kas/Bank Tidak Sehat → skor 75 (Cukup Sehat).
 */
function priorityAssessment(Cooperative $cooperative, ReportingPeriod $period): CooperativePerformanceAssessment
{
    $assessment = CooperativePerformanceAssessment::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'assessed_at' => '2026-08-20',
        'mvp_score_percent' => 75,
    ]);

    foreach (PerformanceIndicator::cases() as $indicator) {
        $credit = in_array($indicator, [PerformanceIndicator::Bopo, PerformanceIndicator::CashToCurrentLiabilities], true) ? 4 : 1;

        $assessment->scores()->create([
            'indicator' => $indicator->value,
            'numerator' => 1,
            'denominator' => 1,
            'ratio_percent' => $indicator === PerformanceIndicator::Bopo ? 112.5 : 100,
            'credit_score' => $credit,
            'category' => HealthCategory::fromCredit($credit)->value,
            'metric_source' => 'manual',
            'sort' => $indicator->sort(),
        ]);
    }

    return $assessment;
}

it('menyusun rincian 6 indikator dengan indikator terburuk paling atas', function (): void {
    priorityAssessment($this->cooperative, $this->period);

    $detail = app(KkpkkOverviewService::class)->cooperativeAssessmentDetail($this->cooperative->id, $this->period);

    expect($detail['score'])->toBe(75.0)
        ->and($detail['category'])->toBe(HealthCategory::CukupSehat)
        ->and($detail['period_label'])->toBe('Triwulan III 2026')
        ->and($detail['indicators'])->toHaveCount(6)
        ->and(array_map(fn (array $row): PerformanceIndicator => $row['indicator'], array_slice($detail['indicators'], 0, 2)))
        ->toBe([PerformanceIndicator::Bopo, PerformanceIndicator::CashToCurrentLiabilities])
        ->and($detail['indicators'][0]['ratio_percent'])->toBe(112.5)
        ->and($detail['indicators'][0]['category'])->toBe(HealthCategory::TidakSehat)
        ->and($detail['indicators'][2]['category'])->toBe(HealthCategory::Sehat);
});

it('mengembalikan null bila koperasi belum dinilai pada periode itu', function (): void {
    expect(app(KkpkkOverviewService::class)->cooperativeAssessmentDetail($this->cooperative->id, $this->period))->toBeNull();
});

it('klik baris antrian prioritas membuka panel penilaian 6 indikator', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();
    priorityAssessment($this->cooperative, $this->period);

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    $component = Livewire::test(PimpinanLaporanPriorities::class, [
        'pageFilters' => ['reporting_period_id' => $this->period->id],
    ])
        ->assertSuccessful()
        ->assertSee('KDKMP Antrian')
        ->assertSee("mountAction('viewAssessment'", false)
        ->assertSee('Lihat penilaian')
        ->mountAction('viewAssessment', ['cooperative' => $this->cooperative->id])
        ->assertActionMounted('viewAssessment');

    expect(mountedModalHtml($component))
        ->toContain('Penilaian 6 indikator kinerja')
        ->toContain('75,0%')
        ->toContain('Cukup Sehat')
        ->toContain(PerformanceIndicator::Bopo->label())
        ->toContain('112,50%')
        ->toContain('Tidak Sehat')
        ->toContain('Pemakaian sistem')
        ->toContain('Buka di KKPKK');
});

it('panel menampilkan keterangan bila koperasi belum dinilai', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    $component = Livewire::test(PimpinanLaporanPriorities::class, [
        'pageFilters' => ['reporting_period_id' => $this->period->id],
    ])
        ->mountAction('viewAssessment', ['cooperative' => $this->cooperative->id]);

    expect(mountedModalHtml($component))->toContain('Belum ada penilaian kinerja untuk Triwulan III 2026');
});

/**
 * Livewire v4 mengirim modal aksi sebagai partial terpisah, jadi isi modal dirender dari aksi yang ter-mount.
 */
function mountedModalHtml(Testable $component): string
{
    return $component->instance()->getMountedAction()->getModalContent()->render();
}
