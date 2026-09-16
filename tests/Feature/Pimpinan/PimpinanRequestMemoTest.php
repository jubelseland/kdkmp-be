<?php

use App\Enums\CooperativeType;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendChart;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendStats;
use App\Models\Cooperative;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Services\Pimpinan\LaporanRingkasService;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('memo request-scoped mencegah hitung ulang summary dengan argumen sama', function (): void {
    Cooperative::create([
        'name' => 'Koperasi Memo',
        'slug' => 'koperasi-memo-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $service = app(KdkmpOverviewService::class);

    $first = PimpinanRequestMemo::remember('test-kdkmp-summary', fn (): array => $service->summary());
    $second = PimpinanRequestMemo::remember('test-kdkmp-summary', fn (): array => throw new RuntimeException('should not recompute'));

    expect($second)->toBe($first)
        ->and($first['total'])->toBeGreaterThanOrEqual(1);
});

it('memo build laporan ringkas hanya menghitung sekali per filter', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $service = app(LaporanRingkasService::class);
    $first = $service->build($period);
    $second = $service->build($period);

    expect($second)->toBe($first)
        ->and($first['filters']['period_label'])->toContain('2026');
});

it('menampilkan empty state tren yang jelas saat belum ada snapshot', function (): void {
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    Livewire::test(PimpinanMonitoringTrendChart::class)
        ->assertSuccessful()
        ->assertDontSee('Tren antar triwulan — belum tersedia')
        ->assertDontSee('rekaman data triwulan');

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    Livewire::test(PimpinanMonitoringTrendStats::class, [
        'reportingPeriodId' => $period->id,
    ])
        ->assertSuccessful()
        ->assertSee('Belum bisa dibandingkan')
        ->assertSee('rekaman data triwulan')
        ->assertDontSee('Status tren');
});
