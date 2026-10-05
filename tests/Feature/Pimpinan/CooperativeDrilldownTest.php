<?php

use App\Enums\ConditionClassification;
use App\Enums\CooperativeType;
use App\Enums\MonitoringStatus;
use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Widgets\PimpinanKdkmpStats;
use App\Filament\Resources\Cooperatives\Pages\ListCooperatives;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeOfficial;
use App\Models\District;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\SystemUsageService;
use App\Support\Pimpinan\CooperativeDrilldownUrl;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('membangun URL drill-down dengan query filters Filament', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));

    $url = CooperativeDrilldownUrl::status('active', 12);

    expect($url)->toContain('/pimpinan/')
        ->and($url)->toContain('filters')
        ->and($url)->toContain('status')
        ->and($url)->toContain('active')
        ->and($url)->toContain('district_id')
        ->and($url)->toContain('12');

    $monitoringUrl = CooperativeDrilldownUrl::monitoring('belum', 5, null);

    expect($monitoringUrl)->toContain('monitoring')
        ->and($monitoringUrl)->toContain('reporting_period_id')
        ->and($monitoringUrl)->toContain('belum');

    $conditionUrl = CooperativeDrilldownUrl::condition(
        ConditionClassification::Prioritas,
        7,
        3,
    );

    expect($conditionUrl)->toContain('condition')
        ->and($conditionUrl)->toContain('prioritas')
        ->and($conditionUrl)->toContain('reporting_period_id')
        ->and($conditionUrl)->toContain('7');
});

it('constrainToLevel memfilter koperasi sesuai level pemakaian', function (): void {
    $belumAkun = Cooperative::create([
        'name' => 'Belum Akun Drill',
        'slug' => 'belum-akun-drill-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $pakaiAktif = Cooperative::create([
        'name' => 'Pakai Aktif Drill',
        'slug' => 'pakai-aktif-drill-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $nik = (string) random_int(1000000000, 9999999999);
    CooperativeOfficial::create([
        'cooperative_id' => $pakaiAktif->id,
        'nik' => $nik,
        'name' => 'Ketua',
        'position' => 'Ketua',
        'board_role' => 'PENGURUS',
    ]);
    Member::create([
        'cooperative_id' => $pakaiAktif->id,
        'user_id' => User::factory()->create(['cooperative_id' => $pakaiAktif->id])->id,
        'nik' => $nik,
        'full_name' => 'Ketua',
        'member_number' => 'MB-'.$nik,
        'membership_status' => 'active',
    ]);
    JournalEntry::create([
        'cooperative_id' => $pakaiAktif->id,
        'journal_date' => now()->toDateString(),
        'description' => 'Jurnal aktif',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $service = app(SystemUsageService::class);

    $belumIds = $service->constrainToLevel(Cooperative::query()->kdkmp(), SystemUsageLevel::BelumAkun)
        ->whereIn('id', [$belumAkun->id, $pakaiAktif->id])
        ->pluck('id');

    $aktifIds = $service->constrainToLevel(Cooperative::query()->kdkmp(), SystemUsageLevel::PakaiAktif)
        ->whereIn('id', [$belumAkun->id, $pakaiAktif->id])
        ->pluck('id');

    expect($belumIds)->toContain($belumAkun->id)
        ->and($belumIds)->not->toContain($pakaiAktif->id)
        ->and($aktifIds)->toContain($pakaiAktif->id)
        ->and($aktifIds)->not->toContain($belumAkun->id);
});

it('filter status dan monitoring di daftar koperasi panel pimpinan bekerja', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $suffix = (string) random_int(1000, 9999);
    $province = Province::create(['code' => substr($suffix, 0, 2), 'name' => 'Provinsi '.$suffix]);
    $regency = Regency::create(['code' => $suffix, 'name' => 'Kabupaten '.$suffix, 'province_id' => $province->id]);
    $district = District::create(['code' => 'D'.$suffix, 'name' => 'Kecamatan '.$suffix, 'regency_id' => $regency->id]);
    $village = Village::create(['code' => 'V'.$suffix, 'name' => 'Desa '.$suffix, 'district_id' => $district->id]);

    $active = Cooperative::create([
        'name' => 'Aktif Drill '.$suffix,
        'slug' => 'aktif-drill-'.$suffix,
        'village_id' => $village->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $inactive = Cooperative::create([
        'name' => 'Nonaktif Drill '.$suffix,
        'slug' => 'nonaktif-drill-'.$suffix,
        'village_id' => $village->id,
        'status' => 'inactive',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $active->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
    ]);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(ListCooperatives::class)
        ->filterTable('status', 'active')
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$inactive]);

    Livewire::test(ListCooperatives::class)
        ->filterTable('status', 'not_active')
        ->assertCanSeeTableRecords([$inactive])
        ->assertCanNotSeeTableRecords([$active]);

    Livewire::test(ListCooperatives::class)
        ->filterTable('district_id', $district->id)
        ->assertCanSeeTableRecords([$active, $inactive]);

    Livewire::test(ListCooperatives::class)
        ->filterTable('monitoring', [
            'reporting_period_id' => $period->id,
            'status' => 'sudah',
        ])
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$inactive]);

    Livewire::test(ListCooperatives::class)
        ->filterTable('monitoring', [
            'reporting_period_id' => $period->id,
            'status' => 'belum',
        ])
        ->assertCanSeeTableRecords([$inactive])
        ->assertCanNotSeeTableRecords([$active]);
});

it('widget overview menampilkan tautan drill-down', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanKdkmpStats::class)
        ->assertSee('Klik kartu untuk membuka daftar KDKMP')
        ->assertSee(CooperativeDrilldownUrl::status('active'), false);
});
