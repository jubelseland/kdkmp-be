<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\RatMeetingStatus;
use App\Models\AccountingPeriodLock;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\ShuPeriod;
use App\Models\User;
use App\Services\RatRatificationService;
use App\Support\PermissionTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Pengesahan', 'slug' => 'koperasi-uji-sah-'.uniqid(), 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->account = fn (string $code): int => ChartOfAccount::where('code', $code)->value('id');

    $this->shuPeriod = function (): ShuPeriod {
        $period = ShuPeriod::create([
            'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
            'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
            'shu_amount' => 1_000_000, 'status' => 'calculated',
        ]);

        $setting = ShuAllocationSetting::create(['cooperative_id' => $this->cooperative->id, 'is_active' => true]);

        foreach (['jasa_modal' => 40, 'jasa_usaha' => 40, 'cadangan_umum' => 20] as $code => $percentage) {
            ShuAllocationItem::create([
                'shu_allocation_setting_id' => $setting->id,
                'shu_allocation_type_id' => ShuAllocationType::create([
                    'cooperative_id' => null, 'name' => $code, 'code' => $code, 'allocation_type' => 'wajib', 'order' => 1,
                ])->id,
                'is_active' => true, 'percentage' => $percentage, 'order' => 1,
            ]);

            $period->allocations()->create([
                'chart_of_account_id' => $code === 'cadangan_umum' ? ($this->account)('3104') : null,
                'allocation_name' => $code, 'allocation_code' => $code, 'allocation_type' => 'wajib',
                'percentage' => $percentage, 'amount' => 10_000 * $percentage, 'is_active' => true, 'order' => 1,
            ]);
        }

        return $period;
    };

    // Rapat berlangsung dengan keputusan atas mata acara SHU dan laporan keuangan sudah dicatat.
    $this->meeting = function (string $type = 'tahunan', ?bool $shuApproved = true, ?bool $financialApproved = true): RatMeeting {
        $meeting = RatMeeting::create([
            'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => $type, 'mode' => 'tatap_muka',
            'title' => 'RAT 2026', 'scheduled_at' => '2027-03-15 09:00:00', 'location' => 'Balai Desa',
        ]);

        foreach ([[RatAgendaItem::CODE_FINANCIAL_STATEMENTS, $financialApproved], [RatAgendaItem::CODE_SHU, $shuApproved]] as $order => [$code, $approved]) {
            $meeting->agendaItems()->create([
                'order' => $order + 1, 'code' => $code, 'title' => $code, 'requires_decision' => true,
                'result' => $approved === null ? null : ($approved ? 'approved' : 'rejected'),
                'decision_method' => 'musyawarah',
            ]);
        }

        // Susunan acara terkunci setelah diumumkan, jadi status berlangsung diset setelah acara dibuat.
        RatMeeting::whereKey($meeting->id)->update(['status' => RatMeetingStatus::InProgress->value, 'started_at' => '2027-03-15 09:30:00']);

        return $meeting->refresh();
    };

    $this->service = app(RatRatificationService::class);
});

it('menolak pengesahan selama masih ada mata acara yang belum diputuskan', function (): void {
    $meeting = ($this->meeting)('tahunan', null);

    expect($this->service->blockers($meeting))->toHaveCount(1)
        ->and(fn () => $this->service->ratify($meeting, 'Ketua', 'Sekretaris'))->toThrow(Exception::class, 'belum diputuskan');

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::InProgress);
});

it('mengesahkan RAT: SHU dibagikan dengan jurnal draft bertanggal RAT dan tahun buku dikunci', function (): void {
    $period = ($this->shuPeriod)();
    $meeting = ($this->meeting)();
    $user = User::factory()->create();

    $ratified = $this->service->ratify($meeting, 'Budi Santoso', 'Siti Aminah', $user->id);

    expect($ratified)
        ->status->toBe(RatMeetingStatus::Ratified)
        ->ratified_by->toBe($user->id)
        ->chairperson_name->toBe('Budi Santoso')
        ->meeting_date->toDateString()->toBe('2027-03-15');

    $period->refresh();
    $journal = JournalEntry::where('reference_type', ShuPeriod::class)->where('reference_id', $period->id)->first();

    expect($period->status)->toBe('distributed')
        ->and($period->rat_date->toDateString())->toBe('2027-03-15')
        ->and($journal->status)->toBe('draft')
        ->and($journal->journal_date->toDateString())->toBe('2027-03-15')
        ->and($ratified->ratification_outcome['shu']['status'])->toBe('distributed')
        ->and($ratified->ratification_outcome['shu']['journal_number'])->toBe($journal->journal_number)
        ->and($ratified->ratification_outcome['locked_months'])->toBe(12)
        ->and(AccountingPeriodLock::where('period_year', 2026)->count())->toBe(12);
});

it('SHU ditolak: SHU tidak dibagikan, rapat tetap disahkan', function (): void {
    $period = ($this->shuPeriod)();
    $ratified = $this->service->ratify(($this->meeting)('tahunan', false), 'Ketua', 'Sekretaris');

    expect($ratified->status)->toBe(RatMeetingStatus::Ratified)
        ->and($ratified->ratification_outcome['shu']['status'])->toBe('rejected')
        ->and($period->fresh()->status)->toBe('calculated')
        ->and($period->fresh()->rat_date)->toBeNull()
        ->and(JournalEntry::where('reference_type', ShuPeriod::class)->exists())->toBeFalse();
});

it('laporan keuangan ditolak: tahun buku tidak dikunci', function (): void {
    ($this->shuPeriod)();
    $ratified = $this->service->ratify(($this->meeting)('tahunan', true, false), 'Ketua', 'Sekretaris');

    expect($ratified->ratification_outcome['locked_months'])->toBe(0)
        ->and(AccountingPeriodLock::count())->toBe(0);
});

it('membatalkan seluruh pengesahan bila pembagian SHU gagal', function (): void {
    $meeting = ($this->meeting)();

    expect(fn () => $this->service->ratify($meeting, 'Ketua', 'Sekretaris'))->toThrow(Exception::class, 'Periode SHU');

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::InProgress)
        ->and(AccountingPeriodLock::count())->toBe(0);
});

it('rapat luar biasa disahkan tanpa tindak lanjut keuangan', function (): void {
    $ratified = $this->service->ratify(($this->meeting)('luar_biasa'), 'Ketua', 'Sekretaris');

    expect($ratified->status)->toBe(RatMeetingStatus::Ratified)
        ->and($ratified->ratification_outcome['locked_months'])->toBe(0)
        ->and(AccountingPeriodLock::count())->toBe(0);
});

it('menolak mengesahkan rapat yang belum berlangsung atau sudah disahkan', function (): void {
    ($this->shuPeriod)();
    $meeting = ($this->meeting)();
    $this->service->ratify($meeting, 'Ketua', 'Sekretaris');

    expect(fn () => $this->service->ratify($meeting->fresh(), 'Ketua', 'Sekretaris'))->toThrow(Exception::class, 'belum dapat disahkan');
});

it('menyajikan berita acara PDF hanya untuk rapat yang disahkan di koperasi sendiri', function (): void {
    Gate::before(fn (): bool => true);
    ($this->shuPeriod)();
    $meeting = ($this->meeting)();
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id, 'full_name' => 'Anggota Hadir', 'member_number' => 'M-001',
        'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
    ]);
    $meeting->attendees()->create(['member_id' => $member->id, 'member_number' => 'M-001', 'member_name' => 'Anggota Hadir', 'status' => 'present', 'attendance_mode' => 'tatap_muka', 'checked_in_at' => now()]);

    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->actingAs($user)->get(route('rat-meetings.minutes', $meeting))->assertNotFound();

    $this->service->ratify($meeting->fresh(), 'Budi Santoso', 'Siti Aminah');

    $this->actingAs($user)->get(route('rat-meetings.minutes', $meeting))
        ->assertSuccessful()
        ->assertHeader('content-type', 'application/pdf');

    $other = User::factory()->create(['cooperative_id' => Cooperative::create([
        'name' => 'Koperasi Lain', 'slug' => 'koperasi-lain-'.uniqid(), 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum,
    ])->id]);

    $this->actingAs($other)->get(route('rat-meetings.minutes', $meeting))->assertForbidden();

    $ops = User::factory()->create(['cooperative_id' => null, 'affiliation' => Affiliation::Ops]);

    $this->actingAs($ops)->get(route('rat-meetings.minutes', $meeting))->assertSuccessful();
});

it('mengizinkan berita acara bagi peran koperasi yang boleh melihat atau mengubah rapat', function (): void {
    ($this->shuPeriod)();
    $meeting = ($this->meeting)();
    $this->service->ratify($meeting->fresh(), 'Budi Santoso', 'Siti Aminah');

    $makeUser = function (array $permissions): User {
        $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        $role = Role::findOrCreate('rat-'.implode('-', $permissions).'-'.uniqid(), 'web');
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
            $role->givePermissionTo($permission);
        }
        PermissionTeam::syncUserRoles($user, [$role->id]);

        return $user->fresh();
    };

    $editor = $makeUser(['Update:RatMeeting']);
    $viewer = $makeUser(['View:RatMeeting']);
    $none = $makeUser(['ViewAny:RatMeeting']);

    foreach ([$editor, $viewer] as $allowed) {
        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        $this->actingAs($allowed)->get(route('rat-meetings.minutes', $meeting))->assertSuccessful();
    }

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $this->actingAs($none)->get(route('rat-meetings.minutes', $meeting))->assertForbidden();
});
