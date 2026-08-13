<?php

use App\Filament\Resources\JournalEntries\Actions\CreateOpeningBalanceAction;

it('menganggap baris kosong belum memiliki entri saldo awal', function (): void {
    expect(CreateOpeningBalanceAction::openingBalanceRowsHaveEntries([]))->toBeFalse()
        ->and(CreateOpeningBalanceAction::openingBalanceRowsHaveEntries([
            ['account_id' => null, 'debit_amount' => 0, 'credit_amount' => 0],
        ]))->toBeFalse();
});

it('menganggap baris dengan akun dan nominal sebagai entri valid', function (): void {
    expect(CreateOpeningBalanceAction::openingBalanceRowsHaveEntries([
        ['account_id' => 1, 'debit_amount' => 1_000_000, 'credit_amount' => 0],
    ]))->toBeTrue();
});

it('menolak saldo awal yang tidak seimbang', function (): void {
    $rows = [
        ['account_id' => 1, 'debit_amount' => 1_000_000, 'credit_amount' => 0],
        ['account_id' => 2, 'debit_amount' => 0, 'credit_amount' => 500_000],
    ];

    expect(CreateOpeningBalanceAction::openingBalanceRowsAreBalanced($rows))->toBeFalse();
});

it('menerima saldo awal yang seimbang', function (): void {
    $rows = [
        ['account_id' => 1, 'debit_amount' => 1_000_000, 'credit_amount' => 0],
        ['account_id' => 2, 'debit_amount' => 0, 'credit_amount' => 1_000_000],
    ];

    expect(CreateOpeningBalanceAction::openingBalanceRowsAreBalanced($rows))->toBeTrue();
});
