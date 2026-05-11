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
        'name' => 'Koperasi Sinkron Test',
        'slug' => 'koperasi-sync-test-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->asset = FixedAsset::create([
        'cooperative_id' => $this->cooperative->id,
        'asset_code' => 'TEST-SYNC-'.uniqid(),
        'asset_name' => 'Aset Sinkron',
        'asset_type' => 'mesin',
        'purchase_date' => '2025-01-15',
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

it('menyelaraskan kolom aset dari riwayat penyusutan saat memproses periode yang sudah ada', function (): void {
    DepreciationEntry::create([
        'fixed_asset_id' => $this->asset->id,
        'journal_entry_id' => null,
        'depreciation_date' => '2026-03-15',
        'depreciation_amount' => 500000,
        'accumulated_depreciation_before' => 0,
        'accumulated_depreciation_after' => 500000,
        'book_value_before' => 30000000,
        'book_value_after' => 29500000,
        'period_month' => 3,
        'period_year' => 2026,
    ]);

    FixedAsset::whereKey($this->asset->id)->update([
        'current_book_value' => 30000000,
        'accumulated_depreciation' => 0,
    ]);

    $asset = $this->asset->fresh();
    expect((float) $asset->current_book_value)->toBe(30000000.0)
        ->and((float) $asset->accumulated_depreciation)->toBe(0.0);

    DepreciationService::processDepreciation($asset, 3, 2026);

    $asset->refresh();

    expect((float) $asset->current_book_value)->toBe(29500000.0)
        ->and((float) $asset->accumulated_depreciation)->toBe(500000.0);
});
