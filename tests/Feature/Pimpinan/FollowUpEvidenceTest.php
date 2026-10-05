<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Filament\Pimpinan\Pages\PembinaanOverview;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\CreateMonitoring;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\EditMonitoring;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\PembinaanOverviewService;
use Database\Seeders\PembinaRoleSeeder;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array{0: Cooperative, 1: ReportingPeriod, 2: CooperativeMonitoring}
 */
function makeEvidenceFixture(bool $withMonitoring = true): array
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Bukti TL',
        'slug' => 'koperasi-bukti-tl-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    if (! $withMonitoring) {
        return [$cooperative, $period, null];
    }

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'visit_date' => '2026-07-15',
        'lhp_date' => '2026-07-15',
        'follow_up_due_at' => '2026-10-13',
    ]);

    return [$cooperative, $period, $monitoring];
}

it('menyimpan metadata bukti saat path evidence diisi', function (): void {
    [, , $monitoring] = makeEvidenceFixture();

    $user = User::factory()->dinas()->create();
    $this->actingAs($user);

    $finding = $monitoring->findings()->create([
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Notulen RAT belum lengkap',
        'recommendation' => 'Lengkapi notulen',
        'status' => FollowUpStatus::Open->value,
        'evidence_path' => 'cooperatives/monitoring-findings/evidence/bukti-rat.pdf',
        'evidence_original_name' => 'bukti-rat.pdf',
        'evidence_notes' => 'Scan notulen RAT',
        'sort' => 0,
    ]);

    $finding->refresh();

    expect($finding->hasEvidence())->toBeTrue()
        ->and($finding->evidence_uploaded_by)->toBe($user->id)
        ->and($finding->evidence_uploaded_at)->not->toBeNull()
        ->and($finding->evidence_url)->not->toBeNull();
});

it('membersihkan metadata bukti saat path dikosongkan', function (): void {
    [, , $monitoring] = makeEvidenceFixture();
    $user = User::factory()->dinas()->create();
    $this->actingAs($user);

    $finding = $monitoring->findings()->create([
        'aspect' => MonitoringAspect::Permodalan->value,
        'finding' => 'Modal tipikal',
        'recommendation' => 'Naikkan simpanan',
        'status' => FollowUpStatus::Open->value,
        'evidence_path' => 'cooperatives/monitoring-findings/evidence/lama.pdf',
        'evidence_original_name' => 'lama.pdf',
        'evidence_notes' => 'catatan',
        'sort' => 0,
    ]);

    $finding->update(['evidence_path' => null]);

    expect($finding->fresh())
        ->evidence_path->toBeNull()
        ->evidence_original_name->toBeNull()
        ->evidence_notes->toBeNull()
        ->evidence_uploaded_at->toBeNull()
        ->evidence_uploaded_by->toBeNull()
        ->and($finding->fresh()->hasEvidence())->toBeFalse();
});

it('form create temuan default status belum selesai tanpa field tindak lanjut', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    [$cooperative, $period] = makeEvidenceFixture(withMonitoring: false);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(CreateMonitoring::class, [
        'parentRecord' => $cooperative,
    ])
        ->fillForm([
            'reporting_period_id' => $period->id,
            'visit_date' => '2026-07-20',
            'lhp_date' => '2026-07-20',
            'findings' => [
                [
                    'aspect' => MonitoringAspect::KinerjaKeuangan->value,
                    'finding' => 'Omset belum tercatat',
                    'recommendation' => 'Input harian',
                ],
            ],
        ])
        ->assertFormFieldIsHidden('findings.0.status')
        ->call('create')
        ->assertHasNoFormErrors();

    $monitoring = CooperativeMonitoring::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('reporting_period_id', $period->id)
        ->first();

    expect($monitoring)->not->toBeNull()
        ->and($monitoring->findings)->toHaveCount(1)
        ->and($monitoring->findings->first()?->status)->toBe(FollowUpStatus::Open)
        ->and($monitoring->findings->first()?->evidence_path)->toBeNull();
});

it('menolak status selesai tanpa bukti di form edit monitoring', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    [$cooperative, , $monitoring] = makeEvidenceFixture();

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(EditMonitoring::class, [
        'record' => $monitoring->getRouteKey(),
        'parentRecord' => $cooperative,
    ])
        ->fillForm([
            'findings' => [
                [
                    'aspect' => MonitoringAspect::KinerjaKeuangan->value,
                    'finding' => 'Omset belum tercatat',
                    'recommendation' => 'Input harian',
                    'status' => FollowUpStatus::Done->value,
                    'completed_at' => '2026-07-25',
                ],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['findings.0.evidence_path']);
});

it('menandai selesai dengan path bukti tersimpan', function (): void {
    [, , $monitoring] = makeEvidenceFixture();

    $pembina = User::factory()->dinas()->create();
    $this->actingAs($pembina);

    $finding = $monitoring->findings()->create([
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Dokumen AD/ART belum diarsip',
        'recommendation' => 'Unggah AD/ART',
        'status' => FollowUpStatus::Done->value,
        'completed_at' => '2026-07-28',
        'evidence_path' => 'cooperatives/monitoring-findings/evidence/ad-art.pdf',
        'evidence_notes' => 'Scan AD/ART',
        'sort' => 0,
    ]);

    expect($finding->fresh())
        ->status->toBe(FollowUpStatus::Done)
        ->and($finding->hasEvidence())->toBeTrue()
        ->and($finding->evidence_path)->toBe('cooperatives/monitoring-findings/evidence/ad-art.pdf')
        ->and($finding->evidence_notes)->toBe('Scan AD/ART')
        ->and($finding->evidence_uploaded_by)->toBe($pembina->id)
        ->and($finding->completed_by)->toBe($pembina->id)
        ->and($finding->evidence_original_name)->toBe('ad-art.pdf');
});

it('menampilkan ringkasan dan kolom bukti di menu pembinaan', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    [, $period, $monitoring] = makeEvidenceFixture();

    $monitoring->findings()->create([
        'aspect' => MonitoringAspect::ProfilRisiko->value,
        'finding' => 'Risiko kredit belum dipantau',
        'recommendation' => 'Buat register risiko',
        'status' => FollowUpStatus::Open->value,
        'evidence_path' => 'cooperatives/monitoring-findings/evidence/register.pdf',
        'evidence_original_name' => 'register.pdf',
        'sort' => 0,
    ]);

    $summary = app(PembinaanOverviewService::class)->summary($period);

    expect($summary['with_evidence'])->toBe(1)
        ->and($summary['findings_total'])->toBe(1);

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    Livewire::test(PembinaanOverview::class, ['reporting_period_id' => $period->id])
        ->assertSuccessful()
        ->assertSee('Sudah ada bukti')
        ->assertCanSeeTableRecords($monitoring->findings)
        ->assertSee('Ada');
});
