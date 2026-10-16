<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\RoleAudience;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\CreateMonitoring;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\EditMonitoring;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Monitoring\FollowUpDueSoon;
use App\Notifications\Monitoring\FollowUpSubmissionReceived;
use App\Notifications\Monitoring\FollowUpSubmissionReviewed;
use App\Notifications\Monitoring\MonitoringResultPublished;
use App\Services\Pimpinan\FollowUpSubmissionService;
use App\Services\Pimpinan\MonitoringNotificationService;
use App\Support\PermissionTeam;
use Database\Seeders\CooperativeMonitoringPermissionSeeder;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
    (new CooperativeMonitoringPermissionSeeder)->run();
    (new PembinaRoleSeeder)->run();

    $this->cooperative = Cooperative::create([
        'name' => 'KDKMP Notifikasi',
        'slug' => 'kdkmp-notifikasi-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $this->period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    $this->viewerRole = Role::findOrCreate('Ketua Koperasi', 'web', RoleAudience::Cooperative);
    $this->viewerRole->syncPermissions([
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
        'Submit:CooperativeMonitoringFinding',
    ]);
    $this->cashierRole = Role::findOrCreate('Kasir Koperasi', 'web', RoleAudience::Cooperative);

    $this->ketua = notificationCooperativeUser($this->cooperative, $this->viewerRole);
    $this->kasir = notificationCooperativeUser($this->cooperative, $this->cashierRole);

    $otherCooperative = Cooperative::create([
        'name' => 'KDKMP Tetangga',
        'slug' => 'kdkmp-tetangga-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $this->otherKetua = notificationCooperativeUser($otherCooperative, $this->viewerRole);

    $this->pembina = User::factory()->dinas()->create();
    $this->pembina->assignRole('pembina');
    $this->dinasTanpaRole = User::factory()->dinas()->create();

    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);
});

function notificationCooperativeUser(Cooperative $cooperative, Role $role): User
{
    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    return $user;
}

function notificationMonitoring(Cooperative $cooperative, ReportingPeriod $period, string $dueAt = '2026-11-08'): CooperativeMonitoring
{
    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'visit_date' => '2026-08-05',
        'lhp_date' => '2026-08-10',
        'follow_up_due_at' => $dueAt,
    ]);

    $monitoring->findings()->create([
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Notulen RAT belum lengkap',
        'recommendation' => 'Lengkapi notulen RAT',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    return $monitoring;
}

it('koperasi diberi tahu saat dinas menerbitkan hasil monitoring dengan rekomendasi', function (): void {
    Notification::fake();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($this->pembina);

    Livewire::test(CreateMonitoring::class, ['parentRecord' => $this->cooperative])
        ->fillForm([
            'reporting_period_id' => $this->period->id,
            'visit_date' => '2026-08-05',
            'lhp_date' => '2026-08-10',
            'findings' => [
                ['aspect' => MonitoringAspect::TataKelola->value, 'finding' => 'A', 'recommendation' => 'Rek A'],
                ['aspect' => MonitoringAspect::KinerjaKeuangan->value, 'finding' => 'B', 'recommendation' => 'Rek B'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    Notification::assertSentTo(
        $this->ketua,
        MonitoringResultPublished::class,
        fn (MonitoringResultPublished $notification): bool => $notification->newRecommendations === 2
            && $notification->isFirstPublication,
    );
    Notification::assertNotSentTo([$this->kasir, $this->otherKetua, $this->pembina], MonitoringResultPublished::class);
});

it('tidak memberi tahu koperasi bila monitoring belum dikunjungi', function (): void {
    Notification::fake();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($this->pembina);

    Livewire::test(CreateMonitoring::class, ['parentRecord' => $this->cooperative])
        ->fillForm([
            'reporting_period_id' => $this->period->id,
            'findings' => [
                ['aspect' => MonitoringAspect::TataKelola->value, 'finding' => 'A', 'recommendation' => 'Rek A'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    Notification::assertNothingSent();
});

it('saat edit, koperasi hanya diberi tahu bila ada rekomendasi baru', function (): void {
    $monitoring = notificationMonitoring($this->cooperative, $this->period);
    Notification::fake();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($this->pembina);

    $component = Livewire::test(EditMonitoring::class, [
        'record' => $monitoring->getRouteKey(),
        'parentRecord' => $this->cooperative,
    ]);

    $component->fillForm(['notes' => 'Catatan tambahan'])->call('save')->assertHasNoFormErrors();
    Notification::assertNothingSent();

    $findings = $component->get('data.findings');
    $findings[(string) Str::uuid()] = [
        'aspect' => MonitoringAspect::Permodalan->value,
        'finding' => 'Modal belum dicatat',
        'recommendation' => 'Catat modal anggota',
        'status' => FollowUpStatus::Open->value,
    ];

    $component->set('data.findings', $findings)->call('save')->assertHasNoFormErrors();

    expect($monitoring->findings()->count())->toBe(2);

    Notification::assertSentTo(
        $this->ketua,
        MonitoringResultPublished::class,
        fn (MonitoringResultPublished $notification): bool => $notification->newRecommendations === 1
            && ! $notification->isFirstPublication,
    );
});

it('pembina diberi tahu saat koperasi mengirim bukti, koperasi diberi tahu hasil verifikasinya', function (): void {
    $monitoring = notificationMonitoring($this->cooperative, $this->period);
    $finding = $monitoring->findings()->first();
    Notification::fake();

    setPermissionsTeamId($this->cooperative->id);
    $service = app(FollowUpSubmissionService::class);
    $submission = $service->submit($this->ketua, $finding, ['bukti.pdf'], [], 'Sudah dilengkapi');
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);

    Notification::assertSentTo($this->pembina, FollowUpSubmissionReceived::class);
    Notification::assertNotSentTo([$this->dinasTanpaRole, $this->ketua, $this->kasir], FollowUpSubmissionReceived::class);

    $service->reject($this->pembina, $submission, 'Tanda tangan pengawas belum ada.');

    Notification::assertSentTo(
        $this->ketua,
        FollowUpSubmissionReviewed::class,
        fn (FollowUpSubmissionReviewed $notification): bool => $notification->toDatabase($this->ketua)['title'] === 'Bukti tindak lanjut ditolak'
            && str_contains($notification->toDatabase($this->ketua)['body'], 'Tanda tangan pengawas belum ada.'),
    );
    Notification::assertNotSentTo([$this->kasir, $this->otherKetua], FollowUpSubmissionReviewed::class);
});

it('mengingatkan koperasi 14 dan 3 hari sebelum batas waktu, kecuali yang sudah mengirim bukti', function (): void {
    $today = Carbon::parse('2026-10-15');

    $dueIn14 = notificationMonitoring($this->cooperative, $this->period, dueAt: '2026-10-29');

    $otherPeriod = ReportingPeriod::create([
        'year' => 2026, 'quarter' => 2, 'start_date' => '2026-04-01', 'end_date' => '2026-06-30', 'status' => 'open',
    ]);
    $alreadySubmitted = notificationMonitoring($this->cooperative, $otherPeriod, dueAt: '2026-10-18');
    setPermissionsTeamId($this->cooperative->id);
    app(FollowUpSubmissionService::class)->submit($this->ketua, $alreadySubmitted->findings()->first(), ['bukti.pdf'], [], 'Sudah');
    setPermissionsTeamId(PermissionTeam::GLOBAL_ID);

    $q1 = ReportingPeriod::create([
        'year' => 2026, 'quarter' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-03-31', 'status' => 'open',
    ]);
    notificationMonitoring($this->cooperative, $q1, dueAt: '2026-10-20');

    Notification::fake();

    $sent = app(MonitoringNotificationService::class)->sendDueReminders($today);

    expect($sent)->toBe(1);
    Notification::assertSentTo(
        $this->ketua,
        FollowUpDueSoon::class,
        fn (FollowUpDueSoon $notification): bool => $notification->monitoring->is($dueIn14) && $notification->daysLeft === 14,
    );
    Notification::assertSentToTimes($this->ketua, FollowUpDueSoon::class, 1);
    Notification::assertNotSentTo($this->kasir, FollowUpDueSoon::class);

    $this->artisan('pimpinan:send-follow-up-reminders')->assertSuccessful();
});

it('notifikasi masuk ke lonceng panel dengan tautan dan juga dikirim lewat email', function (): void {
    $monitoring = notificationMonitoring($this->cooperative, $this->period);

    $notification = new MonitoringResultPublished($monitoring->load(['reportingPeriod', 'cooperative']), 1, true);

    expect($notification->via($this->ketua))->toBe(['database', 'mail'])
        ->and($notification->viaConnections())->toBe(['database' => 'sync']);

    $this->ketua->notify($notification);

    $stored = DatabaseNotification::query()->where('notifiable_id', $this->ketua->id)->sole();
    $mail = $notification->toMail($this->ketua);

    expect($stored->data['format'])->toBe('filament')
        ->and($stored->data['title'])->toBe('Hasil monitoring Triwulan III 2026 tersedia')
        ->and($stored->data['body'])->toContain('1 rekomendasi')
        ->and($stored->data['actions'][0]['url'])->toContain('/hasil-monitoring/'.$monitoring->id)
        ->and($mail->subject)->toBe('Hasil monitoring Triwulan III 2026 tersedia')
        ->and($mail->actionUrl)->toContain('/hasil-monitoring/'.$monitoring->id);
});
