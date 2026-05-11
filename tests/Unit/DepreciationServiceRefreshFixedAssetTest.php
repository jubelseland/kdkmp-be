<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\FixedAsset;
use App\Services\DepreciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Refresh Test',
        'slug' => 'koperasi-refresh-test-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->asset = FixedAsset::create([
        'cooperative_id' => $this->cooperative->id,
        'asset_code' => 'TEST-REFRESH-'.uniqid(),
        'asset_name' => 'Aset Refresh',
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

it('mengembalikan nilai buku ke harga perolehan jika tidak ada riwayat penyusutan', function (): void {
    FixedAsset::whereKey($this->asset->id)->update([
        'current_book_value' => 29000000,
        'accumulated_depreciation' => 1000000,
        'status' => 'fully_depreciated',
    ]);

    DepreciationService::refreshFixedAssetBookValues($this->asset->fresh());

    $fresh = $this->asset->fresh();
    expect((float) $fresh->current_book_value)->toBe(30000000.0)
        ->and((float) $fresh->accumulated_depreciation)->toBe(0.0)
        ->and($fresh->status)->toBe('active');
});
