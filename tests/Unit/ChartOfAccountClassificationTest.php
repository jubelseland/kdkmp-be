<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Support\ChartOfAccountClassification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('memfilter kategori laporan sesuai tipe akun', function (): void {
    expect(array_keys(ChartOfAccountClassification::reportCategoriesFor('asset')))
        ->toContain('Aset Lancar')
        ->not->toContain('Beban Operasional');

    expect(array_keys(ChartOfAccountClassification::reportCategoriesFor('expense')))
        ->toContain('Beban Operasional')
        ->not->toContain('Aset Lancar');
});

it('mewajibkan cash equivalent untuk sub rekening bank', function (): void {
    $coop = Cooperative::create([
        'name' => 'Klasifikasi Coop',
        'slug' => 'klasifikasi-coop-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $bank = ChartOfAccount::create([
        'cooperative_id' => $coop->id,
        'code' => '1102',
        'name' => 'Bank',
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'is_active' => true,
    ]);

    expect(ChartOfAccountClassification::mustUseCashEquivalent('asset', 'Aset Lancar', '11021', $bank->id))
        ->toBeTrue();

    $invalid = ChartOfAccountClassification::validateCashFlowCategory(
        'operating',
        'asset',
        'Aset Lancar',
        '11021',
        $bank->id,
    );

    expect($invalid['valid'])->toBeFalse();

    $valid = ChartOfAccountClassification::validateCashFlowCategory(
        'cash_equivalent',
        'asset',
        'Aset Lancar',
        '11021',
        $bank->id,
    );

    expect($valid['valid'])->toBeTrue();
});

it('melarang cash equivalent pada akun beban', function (): void {
    $result = ChartOfAccountClassification::validateCashFlowCategory(
        'cash_equivalent',
        'expense',
        'Beban Operasional',
        '5201',
        null,
    );

    expect($result['valid'])->toBeFalse();
});

it('mengizinkan operating pada akun beban', function (): void {
    $result = ChartOfAccountClassification::validateCashFlowCategory(
        'operating',
        'expense',
        'Beban Operasional',
        '5201',
        null,
    );

    expect($result['valid'])->toBeTrue();
});

it('scope cash equivalent pada model', function (): void {
    $coop = Cooperative::create([
        'name' => 'Scope Kas Coop',
        'slug' => 'scope-kas-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    ChartOfAccount::create([
        'cooperative_id' => $coop->id,
        'code' => '11021',
        'name' => 'Bank BCA',
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'is_active' => true,
    ]);

    ChartOfAccount::create([
        'cooperative_id' => $coop->id,
        'code' => '5201',
        'name' => 'Beban Listrik',
        'account_type' => 'expense',
        'category' => 'Beban Operasional',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'operating',
        'is_active' => true,
    ]);

    expect(ChartOfAccount::forCooperative($coop->id)->cashEquivalent()->count())->toBe(1);
});
