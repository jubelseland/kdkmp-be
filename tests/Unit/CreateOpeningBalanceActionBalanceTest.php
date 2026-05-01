<?php

use App\Filament\Resources\JournalEntries\Actions\CreateOpeningBalanceAction;
use Tests\TestCase;

uses(TestCase::class);

it('menganggap baris seimbang ketika total debit sama total kredit', function () {
    expect(CreateOpeningBalanceAction::openingBalanceRowsAreBalanced([
        ['debit_amount' => 1000, 'credit_amount' => 0],
        ['debit_amount' => 0, 'credit_amount' => 1000],
    ]))->toBeTrue();
});

it('menganggap tidak seimbang ketika total debit dan kredit berbeda', function () {
    expect(CreateOpeningBalanceAction::openingBalanceRowsAreBalanced([
        ['debit_amount' => 1000, 'credit_amount' => 0],
        ['debit_amount' => 0, 'credit_amount' => 500],
    ]))->toBeFalse();
});

it('mengizinkan selisih sangat kecil karena toleransi pembulatan', function () {
    expect(CreateOpeningBalanceAction::openingBalanceRowsAreBalanced([
        ['debit_amount' => 100.005, 'credit_amount' => 0],
        ['debit_amount' => 0, 'credit_amount' => 100],
    ]))->toBeTrue();
});

it('menjumlahkan debit dan kredit dari beberapa baris', function () {
    [$totalDebit, $totalCredit] = CreateOpeningBalanceAction::sumOpeningBalanceRows([
        ['debit_amount' => '100', 'credit_amount' => null],
        ['debit_amount' => 0, 'credit_amount' => 50.5],
    ]);

    expect($totalDebit)->toBe(100.0);
    expect($totalCredit)->toBe(50.5);
});
