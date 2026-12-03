<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringAspect;
use App\Enums\RoleAudience;
use App\Filament\Resources\MonitoringResults\Pages\ViewMonitoringResult;
use App\Filament\Resources\MonitoringResults\RelationManagers\FindingsRelationManager;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\ReportingPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\Pimpinan\FollowUpSubmissionService;
use App\Services\Pimpinan\PembinaanOverviewService;
use App\Support\PermissionTeam;
use Database\Seeders\CooperativeMonitoringPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const SUBMIT_PERMISSIONS = [
    'ViewAny:CooperativeMonitoring',
    'View:CooperativeMonitoring',
    'Submit:CooperativeMonitoringFinding',
];

/**
 * @return array{cooperative: Cooperative, monitoring: CooperativeMonitoring, finding: CooperativeMonitoringFinding, period: ReportingPeriod}
 */
function submissionFixture(string $name = 'KDKMP Bukti', ?string $visitDate = '2026-08-10'): array
{
    $cooperative = Cooperative::create([
        'name' => $name,
        'slug' => str($name)->slug().'-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::firstOrCreate(
        ['year' => 2026, 'quarter' => 3],
        ['start_date' => '2026-07-01', 'end_date' => '2026-09-30', 'status' => 'open'],
    );

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'visit_date' => $visitDate,
        'lhp_date' => $visitDate,
        'follow_up_due_at' => $visitDate === null ? null : CooperativeMonitoring::computeFollowUpDueAt($visitDate)?->toDateString(),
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

/**
 * @param  list<string>  $permissions
 */
function submissionUser(Cooperative $cooperative, array $permissions = SUBMIT_PERMISSIONS): User
{
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
    (new CooperativeMonitoringPermissionSeeder)->run();

    $role = Role::findOrCreate('Ketua Koperasi', 'web', RoleAudience::Cooperative);
    $role->syncPermissions($permissions);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    setPermissionsTeamId($cooperative->id);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    return $user;
}

function validPdf(string $name = 'bukti.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
}

it('koperasi pemilik dengan permission boleh mengajukan bukti untuk rekomendasi terbuka', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding] = submissionFixture();
    $user = submissionUser($cooperative);

    expect(app(FollowUpSubmissionService::class)->canSubmit($user, $finding))->toBeTrue();
});

it('menolak pengajuan bukti pada kondisi yang tidak diizinkan', function (string $case): void {
    ['cooperative' => $cooperative, 'finding' => $finding] = submissionFixture();
    $service = app(FollowUpSubmissionService::class);

    $user = match ($case) {
        'tanpa permission' => submissionUser($cooperative, ['ViewAny:CooperativeMonitoring', 'View:CooperativeMonitoring']),
        'koperasi lain' => submissionUser(submissionFixture('KDKMP Lain')['cooperative']),
        default => submissionUser($cooperative),
    };

    if ($case === 'rekomendasi selesai') {
        $finding->update(['status' => FollowUpStatus::Done->value, 'completed_at' => '2026-09-01']);
    }

    if ($case === 'masih menunggu verifikasi') {
        $service->submit($user, $finding, ['cooperatives/monitoring-findings/submissions/a.pdf'], [], 'Sudah dilengkapi');
        $finding->unsetRelation('latestSubmission');
    }

    expect($service->canSubmit($user, $finding->fresh()))->toBeFalse()
        ->and(fn () => $service->submit($user, $finding->fresh(), ['x.pdf'], [], 'Catatan'))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'tanpa permission',
    'koperasi lain',
    'rekomendasi selesai',
    'masih menunggu verifikasi',
]);

it('pengajuan tersimpan menunggu verifikasi dan status rekomendasi tetap belum selesai', function (): void {
    ['cooperative' => $cooperative, 'finding' => $finding, 'period' => $period] = submissionFixture();
    $user = submissionUser($cooperative);

    $submission = app(FollowUpSubmissionService::class)->submit(
        $user,
        $finding,
        ['cooperatives/monitoring-findings/submissions/notulen.pdf'],
        ['cooperatives/monitoring-findings/submissions/notulen.pdf' => 'Notulen RAT 2026.pdf'],
        'Notulen RAT sudah dilengkapi dan ditandatangani.',
    );

    $finding->refresh();

    expect($submission->status)->toBe(FollowUpSubmissionStatus::Pending)
        ->and($submission->submitted_by)->toBe($user->id)
        ->and($submission->files())->toBe([[
            'url' => $submission->files()[0]['url'],
            'name' => 'Notulen RAT 2026.pdf',
        ]])
        ->and($finding->status)->toBe(FollowUpStatus::Open)
        ->and($finding->hasPendingSubmission())->toBeTrue()
        ->and(FindingsRelationManager::statusFor($finding->load('latestSubmission'))['label'])->toBe('Menunggu verifikasi')
        // Angka pimpinan belum berubah sampai dinas memverifikasi (tahap 3).
        ->and(app(PembinaanOverviewService::class)->summary($period)['done'])->toBe(0);
});

it('koperasi mengunggah bukti lewat tabel temuan di halaman hasil monitoring', function (): void {
    // Masih di dalam tenggat 90 hari sejak kunjungan 10 Agustus, agar rekomendasi terbuka tidak berstatus Terlambat.
    $this->travelTo('2026-08-15 08:00:00');

    Storage::fake('s3-proxy');
    ['cooperative' => $cooperative, 'monitoring' => $monitoring, 'finding' => $finding] = submissionFixture();
    $this->actingAs(submissionUser($cooperative));

    Livewire::test(FindingsRelationManager::class, [
        'ownerRecord' => $monitoring,
        'pageClass' => ViewMonitoringResult::class,
    ])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$finding])
        ->assertTableColumnStateSet('follow_up_status', 'Belum selesai', $finding)
        ->assertTableActionVisible('submitEvidence', $finding)
        ->callTableAction('submitEvidence', $finding, data: [
            'file_paths' => [validPdf('notulen.pdf'), UploadedFile::fake()->image('foto-rat.jpg')],
            'notes' => 'Notulen dan foto RAT terlampir.',
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Bukti terkirim');

    $submission = $finding->submissions()->first();

    expect($submission)->not->toBeNull()
        ->and($submission->file_paths)->toHaveCount(2)
        // Lewat files(), karena MySQL tidak menjaga urutan kunci objek JSON di kolom file_names.
        ->and(array_column($submission->files(), 'name'))->toBe(['notulen.pdf', 'foto-rat.jpg']);

    foreach ($submission->file_paths as $path) {
        Storage::disk('s3-proxy')->assertExists($path);
    }

    Livewire::test(FindingsRelationManager::class, [
        'ownerRecord' => $monitoring,
        'pageClass' => ViewMonitoringResult::class,
    ])
        ->assertTableColumnStateSet('follow_up_status', 'Menunggu verifikasi', $finding)
        ->assertTableActionHidden('submitEvidence', $finding)
        ->assertTableActionVisible('submissionHistory', $finding);

    $this->view('filament.monitoring.finding-submissions', [
        'submissions' => $finding->submissions()->with(['submittedBy:id,name', 'reviewedBy:id,name'])->get(),
    ])
        ->assertSee('Notulen dan foto RAT terlampir.')
        ->assertSee('notulen.pdf')
        ->assertSee('foto-rat.jpg')
        ->assertSee('Menunggu verifikasi');
});

it('pengajuan wajib ada file dan keterangan', function (): void {
    Storage::fake('s3-proxy');
    ['cooperative' => $cooperative, 'monitoring' => $monitoring, 'finding' => $finding] = submissionFixture();
    $this->actingAs(submissionUser($cooperative));

    Livewire::test(FindingsRelationManager::class, [
        'ownerRecord' => $monitoring,
        'pageClass' => ViewMonitoringResult::class,
    ])
        ->callTableAction('submitEvidence', $finding, data: [
            'file_paths' => [],
            'notes' => '',
        ])
        ->assertHasTableActionErrors(['file_paths' => 'required', 'notes' => 'required']);

    expect($finding->submissions()->exists())->toBeFalse();
});

it('tombol unggah tidak muncul untuk role koperasi tanpa permission submit', function (): void {
    ['cooperative' => $cooperative, 'monitoring' => $monitoring, 'finding' => $finding] = submissionFixture();
    $this->actingAs(submissionUser($cooperative, ['ViewAny:CooperativeMonitoring', 'View:CooperativeMonitoring']));

    Livewire::test(FindingsRelationManager::class, [
        'ownerRecord' => $monitoring,
        'pageClass' => ViewMonitoringResult::class,
    ])
        ->assertCanSeeTableRecords([$finding])
        ->assertTableActionHidden('submitEvidence', $finding);
});
