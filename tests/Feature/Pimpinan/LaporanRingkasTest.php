<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Filament\Pimpinan\Pages\LaporanOverview;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\LaporanRingkasService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menyusun laporan ringkas untuk periode dan kecamatan', function (): void {
    $suffix = (string) random_int(1000, 9999);
    $province = Province::create(['code' => substr($suffix, 0, 2), 'name' => 'Prov Lap '.$suffix]);
    $regency = Regency::create(['code' => $suffix, 'name' => 'Kab Lap '.$suffix, 'province_id' => $province->id]);
    $district = District::create(['code' => 'D'.$suffix, 'name' => 'Kec Lap '.$suffix, 'regency_id' => $regency->id]);
    $village = Village::create(['code' => 'V'.$suffix, 'name' => 'Desa Lap '.$suffix, 'district_id' => $district->id]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Laporan '.$suffix,
        'slug' => 'koperasi-laporan-'.$suffix,
        'village_id' => $village->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'lhp_date' => '2026-02-01',
        'follow_up_due_at' => '2026-05-02',
    ]);

    CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Temuan laporan',
        'recommendation' => 'Perbaiki',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    $report = app(LaporanRingkasService::class)->build($period, $district->id);

    expect($report['filters']['period_label'])->toContain('2026')
        ->and($report['filters']['district_label'])->toBe('Kec Lap '.$suffix)
        ->and($report['profil']['total'])->toBeGreaterThanOrEqual(1)
        ->and($report['monitoring']['done'])->toBeGreaterThanOrEqual(1)
        ->and($report['pembinaan']['findings_total'])->toBeGreaterThanOrEqual(1)
        ->and($report['districts'])->not->toBeEmpty();

    $excel = app(LaporanRingkasService::class)->downloadExcel($period, $district->id);

    expect($excel->headers->get('content-disposition'))
        ->toContain('laporan_ringkas_')
        ->toContain('.xlsx');
});

it('menampilkan halaman laporan pimpinan dan tombol unduh', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(LaporanOverview::class, [
        'filters' => ['reporting_period_id' => $period->id],
    ])
        ->assertSuccessful()
        ->assertSee('Laporan Ringkas')
        ->assertSee('Unduh Excel laporan')
        ->assertSee('Ringkasan utama')
        ->assertSee('Pemetaan 4 warna')
        ->assertSee('Antrian prioritas')
        ->assertSee('Pembinaan & penilaian kinerja')
        ->assertSee('Tren antar periode')
        ->assertSee('Sebaran kecamatan');
});
