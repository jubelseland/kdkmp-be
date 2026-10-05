<?php

use App\Enums\CooperativeType;
use App\Enums\MetricSource;
use App\Enums\MonitoringStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativePeriodSnapshot;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\ReportingPeriod;
use App\Models\Store;
use App\Models\User;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Services\Pimpinan\PeriodSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('menyimpan snapshot per koperasi dengan sumber manual dari monitoring override', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Snapshot Manual',
        'slug' => 'koperasi-snapshot-manual-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => now()->toDateString(),
        'business_volume_override' => 2500000,
        'assets_override' => 9000000,
        'capital_override' => 1000000,
    ]);

    $count = app(PeriodSnapshotService::class)->capture($period);

    expect($count)->toBeGreaterThanOrEqual(1);

    $snapshot = CooperativePeriodSnapshot::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('reporting_period_id', $period->id)
        ->first();

    expect($snapshot)->not->toBeNull()
        ->and((float) $snapshot->business_volume)->toBe(2500000.0)
        ->and($snapshot->business_volume_source)->toBe(MetricSource::Manual)
        ->and((float) $snapshot->assets)->toBe(9000000.0)
        ->and($snapshot->assets_source)->toBe(MetricSource::Manual)
        ->and($snapshot->system_usage_level)->toBe(SystemUsageLevel::BelumAkun);
});

it('menggunakan snapshot terkunci di KdkmpOverviewService, bukan omset live baru', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Snapshot Live',
        'slug' => 'koperasi-snapshot-live-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $cashier = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Snapshot',
        'slug' => 'toko-snapshot-'.uniqid(),
        'is_active' => true,
    ]);
    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    PosTransaction::create([
        'transaction_number' => 'TRX-SNAP-1',
        'store_id' => $store->id,
        'cooperative_id' => $cooperative->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => 100000,
        'total_amount' => 100000,
        'transaction_date' => '2026-05-10',
        'status' => 'completed',
    ]);

    $service = app(PeriodSnapshotService::class);
    $service->capture($period);
    $period->update(['status' => ReportingPeriodStatus::Locked->value]);
    $period->refresh();

    PosTransaction::create([
        'transaction_number' => 'TRX-SNAP-2',
        'store_id' => $store->id,
        'cooperative_id' => $cooperative->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => 999999,
        'total_amount' => 999999,
        'transaction_date' => '2026-05-20',
        'status' => 'completed',
    ]);

    $summary = app(KdkmpOverviewService::class)->summary(null, $period);

    expect($summary['period']['data_mode'])->toBe('snapshot')
        ->and($summary['business_volume'])->toBe(100000.0)
        ->and($summary['total'])->toBeGreaterThanOrEqual(1);
});

it('command pimpinan:capture-period-snapshots menulis snapshot dan bisa mengunci', function (): void {
    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    Cooperative::create([
        'name' => 'Koperasi Command Snap',
        'slug' => 'koperasi-command-snap-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $exit = Artisan::call('pimpinan:capture-period-snapshots', [
        'period' => $period->id,
        '--lock' => true,
    ]);

    expect($exit)->toBe(0)
        ->and(CooperativePeriodSnapshot::query()->where('reporting_period_id', $period->id)->exists())->toBeTrue()
        ->and($period->fresh()->isLocked())->toBeTrue();
});
