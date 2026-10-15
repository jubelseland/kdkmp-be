<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Filament\Pimpinan\Pages\KkpkkOverview;
use App\Filament\Pimpinan\Pages\PembinaanOverview;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KkpkkOverviewService;
use App\Services\Pimpinan\PembinaanOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menghitung ringkasan temuan dan overdue dari monitoring BA LHP', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Skeleton Pembinaan',
        'slug' => 'koperasi-skeleton-pembinaan-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'lhp_date' => now()->subDays(100)->toDateString(),
        'follow_up_due_at' => now()->subDays(10)->toDateString(),
    ]);

    CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::TataKelola->value,
        'finding' => 'Administrasi belum lengkap',
        'recommendation' => 'Lengkapi notulen',
        'status' => FollowUpStatus::Open->value,
        'sort' => 0,
    ]);

    CooperativeMonitoringFinding::create([
        'cooperative_monitoring_id' => $monitoring->id,
        'aspect' => MonitoringAspect::Permodalan->value,
        'finding' => 'Modal tipis',
        'recommendation' => 'Naikkan simpanan',
        'status' => FollowUpStatus::Open->value,
        'sort' => 1,
    ]);

    $summary = app(PembinaanOverviewService::class)->summary($period);

    expect($summary['with_findings'])->toBe(1)
        ->and($summary['findings_total'])->toBe(2)
        ->and($summary['overdue'])->toBe(2)
        ->and($summary['open'])->toBe(0)
        ->and($summary['by_aspect'][MonitoringAspect::TataKelola->value]['count'])->toBe(1)
        ->and($summary['by_aspect'][MonitoringAspect::Permodalan->value]['count'])->toBe(1);
});

it('menyediakan referensi KKPKK dengan daftar 6 indikator MVP', function (): void {
    $reference = app(KkpkkOverviewService::class)->reference();

    expect($reference['available'])->toBeTrue()
        ->and($reference['reason'])->toBe('mvp_six_indicators')
        ->and($reference['aspects'])->toHaveCount(4)
        ->and(collect($reference['aspects'])->sum('weight_percent'))->toBe(100)
        ->and($reference['predicates'])->toHaveCount(4)
        ->and($reference['mvp_indicators'])->toHaveCount(6);
});

it('menolak akses menu pembinaan dan kkpkk tanpa permission', function (): void {
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    $this->get(PembinaanOverview::getUrl(panel: 'pimpinan'))->assertForbidden();
    $this->get(KkpkkOverview::getUrl(panel: 'pimpinan'))->assertForbidden();
});

it('menampilkan skeleton menu pembinaan dan kkpkk untuk pimpinan', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PembinaanOverview::class)
        ->assertSuccessful()
        ->assertSee('Pembinaan & Tindak Lanjut')
        ->assertSee('Status tindak lanjut')
        ->assertSee('Terlambat')
        ->assertSee('Belum selesai')
        ->assertSee('Perlu ditindaklanjuti')
        ->assertSee('Daftar rekomendasi')
        ->assertSee('Menunggu verifikasi')
        ->assertSee('Koperasi mengunggah bukti tindak lanjut')
        ->assertDontSee('Upload bukti dari akun koperasi belum tersedia')
        ->assertSee('klasifikasi 4 warna');

    Livewire::test(KkpkkOverview::class)
        ->assertSuccessful()
        ->assertSee('Indikator Kinerja KDKMP')
        ->assertSee('6 indikator kinerja')
        ->assertSee('Sebaran hasil penilaian')
        ->assertSee('Skor ≥ 80')
        ->assertSee('Rentabilitas Aset')
        ->assertSee('Referensi KKPKK penuh');
});
