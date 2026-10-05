<?php

use App\Enums\ConditionClassification;
use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Pages\Dashboard as PimpinanDashboard;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\CooperativePeriodSnapshot;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\ConditionClassificationService;
use App\Services\Pimpinan\DistrictConditionReportService;
use App\Services\Pimpinan\PeriodSnapshotService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menyimpan condition_classification saat capture snapshot', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => ReportingPeriodStatus::Open->value,
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Snapshot Kondisi',
        'slug' => 'koperasi-snapshot-kondisi-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'follow_up_due_at' => now()->subDays(3)->toDateString(),
    ]);

    CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Temuan overdue',
        'recommendation' => 'Segera',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    app(PeriodSnapshotService::class)->capture($period);

    $snapshot = CooperativePeriodSnapshot::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('reporting_period_id', $period->id)
        ->first();

    expect($snapshot)->not->toBeNull()
        ->and($snapshot->condition_classification)->toBe(ConditionClassification::Prioritas)
        ->and($snapshot->condition_dimensions)->toBeArray()
        ->and($snapshot->condition_dimensions['reasons'] ?? [])->not->toBeEmpty();
});

it('membaca klasifikasi dari snapshot saat periode terkunci', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => ReportingPeriodStatus::Locked->value,
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Snapshot Locked',
        'slug' => 'koperasi-snapshot-locked-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativePeriodSnapshot::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'cooperative_status' => 'active',
        'members_count' => 10,
        'pengurus_count' => 3,
        'pengawas_count' => 2,
        'linked_officials_count' => 1,
        'business_volume' => 0,
        'business_volume_source' => 'system',
        'assets_source' => 'unavailable',
        'capital_source' => 'unavailable',
        'system_usage_level' => SystemUsageLevel::PakaiAktif->value,
        'condition_classification' => ConditionClassification::Baik->value,
        'condition_dimensions' => ['reasons' => ['Snapshot test']],
        'captured_at' => now(),
    ]);

    $map = app(ConditionClassificationService::class)
        ->classifyScope(null, $period);

    expect($map[$cooperative->id]['classification'])->toBe(ConditionClassification::Baik);
});

it('menyusun baris laporan kecamatan dan mengunduh csv', function (): void {
    $suffix = (string) random_int(1000, 9999);
    $province = Province::create(['code' => substr($suffix, 0, 2), 'name' => 'Provinsi Cond '.$suffix]);
    $regency = Regency::create(['code' => $suffix, 'name' => 'Kab Cond '.$suffix, 'province_id' => $province->id]);
    $district = District::create(['code' => 'D'.$suffix, 'name' => 'Kec Cond '.$suffix, 'regency_id' => $regency->id]);
    $village = Village::create(['code' => 'V'.$suffix, 'name' => 'Desa Cond '.$suffix, 'district_id' => $district->id]);

    Cooperative::create([
        'name' => 'Koperasi Cond District '.$suffix,
        'slug' => 'koperasi-cond-district-'.$suffix,
        'village_id' => $village->id,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $service = app(DistrictConditionReportService::class);
    $rows = $service->rows();

    expect($rows->firstWhere('district_id', $district->id))->not->toBeNull()
        ->and($rows->firstWhere('district_id', $district->id)['total'])->toBeGreaterThanOrEqual(1);

    $response = $service->downloadExcel();

    expect($response->headers->get('content-disposition'))
        ->toContain('laporan_kondisi_kecamatan_')
        ->toContain('.xlsx');
});

it('menampilkan tombol ekspor excel di dashboard pimpinan', function (): void {
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanDashboard::class)
        ->assertSuccessful()
        ->assertSee('Ekspor Excel kecamatan')
        ->assertSee('Sebaran kondisi per kecamatan');
});
