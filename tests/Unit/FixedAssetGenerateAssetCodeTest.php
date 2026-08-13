<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\FixedAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('menghindari bentrok kode saat aset lama di-soft-delete', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Kode Aset',
        'slug' => 'koperasi-kode-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $datePart = now()->format('Ymd');
    $code1 = 'ASET-'.$datePart.'-0001';

    $first = FixedAsset::create([
        'cooperative_id' => $cooperative->id,
        'asset_code' => $code1,
        'asset_name' => 'Aset satu',
        'asset_type' => 'mesin',
        'purchase_date' => now()->toDateString(),
        'purchase_price' => 1000,
        'payment_method_type' => 'cash',
        'depreciation_method' => 'straight_line',
        'useful_life_value' => 1,
        'useful_life_unit' => 'years',
        'residual_value' => 0,
        'current_book_value' => 1000,
        'accumulated_depreciation' => 0,
        'chart_of_account_id' => null,
        'depreciation_account_id' => null,
        'accumulation_account_id' => null,
        'status' => 'active',
        'notes' => null,
    ]);

    $first->delete();

    $next = FixedAsset::generateAssetCode((int) $cooperative->id);

    expect($next)->toBe('ASET-'.$datePart.'-0002');
});
