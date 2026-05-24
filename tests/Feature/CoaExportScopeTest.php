<?php

use App\Enums\CooperativeType;
use App\Exports\GeneralLedgerExport;
use App\Exports\TrialBalanceExport;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

function makeCoopForCoaScope(string $slug): Cooperative
{
    return Cooperative::create([
        'name'    => 'Koperasi '.$slug,
        'slug'    => $slug,
        'status'  => 'active',
        'type'    => CooperativeType::Umum,
    ]);
}

function makeCoaForScope(string $code, string $name, ?int $cooperativeId): ChartOfAccount
{
    return ChartOfAccount::create([
        'cooperative_id' => $cooperativeId,
        'code'           => $code,
        'name'           => $name,
        'account_type'   => 'asset',
        'normal_balance' => 'debit',
        'is_active'      => true,
    ]);
}

it('scopeForCooperative menampilkan coa global dan coa milik koperasi, tidak bocor ke koperasi lain', function (): void {
    $coopA = makeCoopForCoaScope('scope-coop-a-'.uniqid());
    $coopB = makeCoopForCoaScope('scope-coop-b-'.uniqid());

    $globalCoa = makeCoaForScope('9001', 'Global Akun', null);
    $coaA      = makeCoaForScope('9002', 'Akun Koperasi A', $coopA->id);
    $coaB      = makeCoaForScope('9003', 'Akun Koperasi B', $coopB->id);

    $idsForA = ChartOfAccount::forCooperative($coopA->id)->pluck('id');
    $idsForB = ChartOfAccount::forCooperative($coopB->id)->pluck('id');

    expect($idsForA)->toContain($globalCoa->id)
        ->toContain($coaA->id)
        ->not->toContain($coaB->id);

    expect($idsForB)->toContain($globalCoa->id)
        ->toContain($coaB->id)
        ->not->toContain($coaA->id);
});

it('TrialBalanceExport hanya memuat COA relevan untuk koperasi', function (): void {
    $coopA = makeCoopForCoaScope('tb-export-a-'.uniqid());
    $coopB = makeCoopForCoaScope('tb-export-b-'.uniqid());

    $globalCoa = makeCoaForScope('9011', 'Global TB', null);
    $coaA      = makeCoaForScope('9012', 'Akun A (TB)', $coopA->id);
    $coaB      = makeCoaForScope('9013', 'Akun B (TB)', $coopB->id);

    $export = new TrialBalanceExport($coopA->id, now()->format('Y-m-d'));
    $codesInExport = $export->collection()->pluck('account_code');

    expect($codesInExport)->toContain('9011')
        ->toContain('9012')
        ->not->toContain('9013');
});

it('GeneralLedgerExport hanya memuat COA relevan untuk koperasi', function (): void {
    $coopA = makeCoopForCoaScope('gl-export-a-'.uniqid());
    $coopB = makeCoopForCoaScope('gl-export-b-'.uniqid());

    $globalCoa = makeCoaForScope('9021', 'Global GL', null);
    $coaA      = makeCoaForScope('9022', 'Akun A (GL)', $coopA->id);
    $coaB      = makeCoaForScope('9023', 'Akun B (GL)', $coopB->id);

    $export = new GeneralLedgerExport(
        $coopA->id,
        now()->startOfMonth()->format('Y-m-d'),
        now()->format('Y-m-d')
    );

    // collection() mengembalikan array numerik; indeks 0 = kode akun
    $codesInExport = $export->collection()->map(fn ($row) => $row[0]);

    expect($codesInExport)->toContain('9021')
        ->toContain('9022')
        ->not->toContain('9023');
});
