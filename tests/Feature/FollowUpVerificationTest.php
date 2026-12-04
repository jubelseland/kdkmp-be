<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\FollowUpDisplayStatus;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringAspect;
use App\Enums\RoleAudience;
use App\Filament\Superadmin\Resources\FollowUpSubmissions\FollowUpSubmissionResource;
use App\Filament\Superadmin\Resources\FollowUpSubmissions\Pages\ListFollowUpSubmissions;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\CooperativeMonitoringFindingSubmission;
use App\Models\ReportingPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\Pimpinan\ConditionClassificationService;
use App\Services\Pimpinan\FollowUpSubmissionService;
use App\Services\Pimpinan\PembinaanOverviewService;
use App\Support\PermissionTeam;
use Database\Seeders\CooperativeMonitoringPermissionSeeder;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * LHP 10 Jan 2026 → batas tindak lanjut 10 Apr 2026 (sudah lewat).
 *
 * @return array{cooperative: Cooperative, monitoring: CooperativeMonitoring, finding: CooperativeMonitoringFinding, period: ReportingPeriod}
 */
function verificationFixture(): array
{
    $cooperative = Cooperative::create([
        'name' => 'KDKMP Verifikasi',
        'slug' => 'kdkmp-verifikasi-'.uniqid(),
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

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'visit_date' => '2026-01-05',
        'lhp_date' => '2026-01-10',
        'follow_up_due_at' => '2026-04-10',
    ]);

    $finding = $monitoring->findings()->create([
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Notulen RAT belum lengkap',
        'recommendation' => 'Lengkapi notulen RAT',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    return compact('cooperative', 'monitoring', 'finding', 'period');
}

function verificationCooperativeUser(Cooperative $cooperative): User
{
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
    (new CooperativeMonitoringPermissionSeeder)->run();

    $role = Role::findOrCreate('Ketua Koperasi', 'web', RoleAudience::Cooperative);
    $role->syncPermissions([
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
        'Submit:CooperativeMonitoringFinding',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);
    setPermissionsTeamId($cooperative->id);

    return $user;
}

function verificationPembina(): User
{
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
    (new PembinaRoleSeeder)->run();

    $pembina = User::factory()->dinas()->create(['name' => 'Pembina Dinas']);
    $pembina->assignRole('pembina');

    return $pembina;
}

/**
 * Koperasi mengirim bukti pada tanggal tertentu.
 */
function submitEvidenceAt(string $date, CooperativeMonitoringFinding $finding, User $cooperativeUser): CooperativeMonitoringFindingSubmission
{
    test()->travelTo($date.' 10:00:00');

    $submission = app(FollowUpSubmissionService::class)->submit(
        $cooperativeUser,
        $finding->fresh(),
        ['cooperatives/monitoring-findings/submissions/notulen.pdf', 'cooperatives/monitoring-findings/submissions/foto.jpg'],
        [
            'cooperatives/monitoring-findings/submissions/notulen.pdf' => 'Notulen RAT.pdf',
            'cooperatives/monitoring-findings/submissions/foto.jpg' => 'Foto RAT.jpg',
        ],
        'Notulen sudah dilengkapi.',
    );

    test()->travelBack();
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);

    return $submission;
}

it('menerima bukti: rekomendasi selesai pada tanggal kirim dan bukti tercatat', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding] = verificationFixture();
    $submission = submitEvidenceAt('2026-04-01', $finding, verificationCooperativeUser($cooperative));
    $pembina = verificationPembina();

    app(FollowUpSubmissionService::class)->accept($pembina, $submission, 'Lengkap.');

    $submission->refresh();
    $finding->refresh();

    expect($submission->status)->toBe(FollowUpSubmissionStatus::Accepted)
        ->and($submission->reviewed_by)->toBe($pembina->id)
        ->and($submission->review_notes)->toBe('Lengkap.')
        ->and($finding->status)->toBe(FollowUpStatus::Done)
        ->and($finding->completed_at->toDateString())->toBe('2026-04-01')
        ->and($finding->completed_by)->toBe($pembina->id)
        ->and($finding->evidence_path)->toBe('cooperatives/monitoring-findings/submissions/notulen.pdf')
        ->and($finding->evidence_original_name)->toBe('Notulen RAT.pdf')
        ->and($finding->evidence_notes)->toBe('Notulen sudah dilengkapi.')
        ->and($finding->evidence_uploaded_by)->toBe($submission->submitted_by)
        ->and($finding->displayStatus())->toBe(FollowUpDisplayStatus::Done)
        ->and(fn () => app(FollowUpSubmissionService::class)->accept($pembina, $submission))
        ->toThrow(InvalidArgumentException::class, 'sudah diverifikasi');
});

it('menolak bukti wajib dengan catatan dan koperasi bisa mengunggah ulang', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding] = verificationFixture();
    $cooperativeUser = verificationCooperativeUser($cooperative);
    $submission = submitEvidenceAt('2026-04-01', $finding, $cooperativeUser);
    $pembina = verificationPembina();
    $service = app(FollowUpSubmissionService::class);

    expect(fn () => $service->reject($pembina, $submission, ''))
        ->toThrow(InvalidArgumentException::class, 'Catatan penolakan wajib diisi.');

    $service->reject($pembina, $submission, 'Notulen belum ditandatangani pengawas.');

    expect($submission->refresh()->status)->toBe(FollowUpSubmissionStatus::Rejected)
        ->and($submission->review_notes)->toBe('Notulen belum ditandatangani pengawas.')
        ->and($finding->refresh()->status)->toBe(FollowUpStatus::Open);

    setPermissionsTeamId($cooperative->id);
    expect($service->canSubmit($cooperativeUser, $finding->fresh()))->toBeTrue();

    submitEvidenceAt('2026-04-05', $finding, $cooperativeUser);

    expect($finding->submissions()->count())->toBe(2)
        ->and($finding->fresh()->latestSubmission->status)->toBe(FollowUpSubmissionStatus::Pending);
});

it('hanya akun dinas berwenang yang bisa memverifikasi', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding] = verificationFixture();
    $cooperativeUser = verificationCooperativeUser($cooperative);
    $submission = submitEvidenceAt('2026-04-01', $finding, $cooperativeUser);
    $service = app(FollowUpSubmissionService::class);

    $dinasWithoutRole = User::factory()->dinas()->create();

    expect($service->canReview($cooperativeUser))->toBeFalse()
        ->and($service->canReview($dinasWithoutRole))->toBeFalse()
        ->and($service->canReview(verificationPembina()))->toBeTrue()
        ->and(fn () => $service->accept($dinasWithoutRole, $submission))->toThrow(InvalidArgumentException::class);

    $this->actingAs($dinasWithoutRole)
        ->get(FollowUpSubmissionResource::getUrl('index', panel: 'superadmin'))
        ->assertForbidden();
});

it('bukti yang dikirim sebelum batas waktu tidak dihitung terlambat walau diverifikasi setelahnya', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding, 'period' => $period] = verificationFixture();
    submitEvidenceAt('2026-04-01', $finding, verificationCooperativeUser($cooperative));

    $finding = CooperativeMonitoringFinding::query()->with(['monitoring', 'latestSubmission'])->find($finding->id);
    $pembinaan = app(PembinaanOverviewService::class);
    $summary = $pembinaan->summary($period);

    expect($finding->displayStatus())->toBe(FollowUpDisplayStatus::Submitted)
        ->and($finding->isOverdue())->toBeFalse()
        ->and($summary['submitted'])->toBe(1)
        ->and($summary['overdue'])->toBe(0)
        ->and($pembinaan->applyDisplayStatusFilter($pembinaan->findingsQuery($period), 'submitted')->pluck('id')->all())->toBe([$finding->id])
        ->and($pembinaan->applyDisplayStatusFilter($pembinaan->findingsQuery($period), 'overdue')->exists())->toBeFalse()
        ->and($pembinaan->applyDisplayStatusFilter($pembinaan->findingsQuery($period), 'open')->exists())->toBeFalse();

    $reasons = app(ConditionClassificationService::class)->classifyScopeLive(null, $period)[$cooperative->id]['reasons'];

    expect(implode(' | ', $reasons))->toContain('ada rekomendasi open')
        ->not->toContain('terlambat');
});

it('bukti yang dikirim setelah batas waktu tetap dihitung terlambat', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding, 'period' => $period] = verificationFixture();
    submitEvidenceAt('2026-05-01', $finding, verificationCooperativeUser($cooperative));

    $finding = CooperativeMonitoringFinding::query()->with(['monitoring', 'latestSubmission'])->find($finding->id);
    $pembinaan = app(PembinaanOverviewService::class);

    expect($finding->displayStatus())->toBe(FollowUpDisplayStatus::Overdue)
        ->and($pembinaan->summary($period)['overdue'])->toBe(1)
        ->and($pembinaan->applyDisplayStatusFilter($pembinaan->findingsQuery($period), 'overdue')->pluck('id')->all())->toBe([$finding->id])
        ->and($pembinaan->applyDisplayStatusFilter($pembinaan->findingsQuery($period), 'submitted')->exists())->toBeFalse();
});

it('pembina memverifikasi lewat antrian verifikasi tindak lanjut', function (): void {
    ['cooperative' => $cooperative, 'monitoring' => $monitoring] = verificationFixture();
    $cooperativeUser = verificationCooperativeUser($cooperative);

    $second = $monitoring->findings()->create([
        'aspect' => MonitoringAspect::KinerjaKeuangan->value,
        'finding' => 'Kas belum direkonsiliasi',
        'recommendation' => 'Rekonsiliasi kas bulanan',
        'status' => FollowUpStatus::Open->value,
        'sort' => 1,
    ]);

    $toAccept = submitEvidenceAt('2026-04-01', $monitoring->findings()->first(), $cooperativeUser);
    $toReject = submitEvidenceAt('2026-04-02', $second, $cooperativeUser);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs(verificationPembina());

    Livewire::test(ListFollowUpSubmissions::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$toAccept, $toReject])
        ->assertSee('Notulen RAT.pdf')
        ->callTableAction('accept', $toAccept, data: ['review_notes' => null])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Bukti diterima')
        ->callTableAction('reject', $toReject, data: ['review_notes' => ''])
        ->assertHasTableActionErrors(['review_notes' => 'required'])
        // Modal masih terbuka setelah validasi gagal, jadi lengkapi lalu kirim ulang modal yang sama.
        ->setTableActionData(['review_notes' => 'Lampirkan rekonsiliasi bulan Maret.'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertNotified('Bukti ditolak');

    expect($toAccept->refresh()->status)->toBe(FollowUpSubmissionStatus::Accepted)
        ->and($toReject->refresh()->status)->toBe(FollowUpSubmissionStatus::Rejected)
        ->and(FollowUpSubmissionResource::getNavigationBadge())->toBeNull();

    Livewire::test(ListFollowUpSubmissions::class)
        ->assertCanNotSeeTableRecords([$toAccept, $toReject]);
});
