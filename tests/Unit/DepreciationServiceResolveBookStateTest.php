<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Services\DepreciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Resolve Test',
        'slug' => 'koperasi-resolve-test-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->asset = FixedAsset::create([
        'cooperative_id' => $this->cooperative->id,
        'asset_code' => 'TEST-RESOLVE-'.uniqid(),
        'asset_name' => 'Aset Resolve',
        'asset_type' => 'mesin',
        'purchase_date' => '2026-01-01',
        'purchase_price' => 30000000,
        'payment_method_type' => 'cash',
        'depreciation_method' => 'straight_line',
        'useful_life_value' => 5,
        'useful_life_unit' => 'years',
        'residual_value' => 0,
        'current_book_value' => 30000000,
        'accumulated_depreciation' => 0,
        'chart_of_account_id' => null,
        'depreciation_account_id' => null,
        'accumulation_account_id' => null,
        'status' => 'active',
        'notes' => null,
    ]);
});

function resolveBookStateBeforePeriod(FixedAsset $asset, int $month, int $year): array
{
    $method = new ReflectionMethod(DepreciationService::class, 'resolveBookStateBeforePeriod');
    $method->setAccessible(true);

    return $method->invoke(null, $asset, $month, $year);
}

it('memakai harga perolehan untuk periode awal walau sudah ada entri bulan berikutnya di basis data', function (): void {
    DepreciationEntry::create([
        'fixed_asset_id' => $this->asset->id,
        'journal_entry_id' => null,
        'depreciation_date' => '2026-05-01',
        'depreciation_amount' => 500000,
        'accumulated_depreciation_before' => 500000,
        'accumulated_depreciation_after' => 1000000,
        'book_value_before' => 29500000,
        'book_value_after' => 29000000,
        'period_month' => 5,
        'period_year' => 2026,
    ]);

    $state = resolveBookStateBeforePeriod($this->asset->fresh(), 2, 2026);

    expect($state['book_value'])->toBe(30000000.0)
        ->and($state['accumulated_depreciation'])->toBe(0.0);
});

it('memakai nilai sesudah dari entri kronologis tepat sebelum periode yang diminta', function (): void {
    DepreciationEntry::create([
        'fixed_asset_id' => $this->asset->id,
        'journal_entry_id' => null,
        'depreciation_date' => '2026-02-01',
        'depreciation_amount' => 500000,
        'accumulated_depreciation_before' => 0,
        'accumulated_depreciation_after' => 500000,
        'book_value_before' => 30000000,
        'book_value_after' => 29500000,
        'period_month' => 2,
        'period_year' => 2026,
    ]);

    $state = resolveBookStateBeforePeriod($this->asset->fresh(), 3, 2026);

    expect($state['book_value'])->toBe(29500000.0)
        ->and($state['accumulated_depreciation'])->toBe(500000.0);
});
