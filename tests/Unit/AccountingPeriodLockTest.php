<?php

use App\Enums\CooperativeType;
use App\Models\AccountingPeriodLock;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\AccountingPeriodLockService;
use App\Services\JournalEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function makeCooperativeForAccountingLockTest(): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi Lock Test',
        'slug' => 'koperasi-lock-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
}

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('mencegah pembuatan jurnal pada periode yang dikunci', function () {
    $cooperative = makeCooperativeForAccountingLockTest();

    AccountingPeriodLock::create([
        'cooperative_id' => $cooperative->id,
        'period_year' => 2026,
        'period_month' => 1,
        'locked_at' => now(),
    ]);

    expect(fn () => JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-01-15',
        'description' => 'Jurnal di periode terkunci',
        'journal_type' => 'general',
        'status' => 'draft',
    ]))->toThrow(RuntimeException::class, 'sudah dikunci');
});

it('mencegah posting jurnal pada periode yang dikunci', function () {
    $cooperative = makeCooperativeForAccountingLockTest();

    $debitAccount = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1111',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $creditAccount = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-01-10',
        'description' => 'Jurnal draft untuk test post',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $debitAccount->id,
        'debit_amount' => 100000,
        'credit_amount' => 0,
        'order' => 0,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $creditAccount->id,
        'debit_amount' => 0,
        'credit_amount' => 100000,
        'order' => 1,
    ]);

    AccountingPeriodLock::create([
        'cooperative_id' => $cooperative->id,
        'period_year' => 2026,
        'period_month' => 1,
        'locked_at' => now(),
    ]);

    $service = app(JournalEntryService::class);

    expect(fn () => $service->post($journal->fresh()))
        ->toThrow(RuntimeException::class, 'sudah dikunci');
});

it('tetap bisa membuat jurnal pada periode yang tidak dikunci', function () {
    $cooperative = makeCooperativeForAccountingLockTest();

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-01',
        'description' => 'Jurnal periode terbuka',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    expect($journal->exists)->toBeTrue();
});

it('dapat lock dan unlock periode melalui service', function () {
    $cooperative = makeCooperativeForAccountingLockTest();
    $service = app(AccountingPeriodLockService::class);

    $lock = $service->lock($cooperative->id, 2026, 3, 'Tutup buku Maret');

    expect($lock->exists)->toBeTrue();
    expect($service->isLocked($cooperative->id, '2026-03-01'))->toBeTrue();

    $isUnlocked = $service->unlock($cooperative->id, 2026, 3);

    expect($isUnlocked)->toBeTrue();
    expect($service->isLocked($cooperative->id, '2026-03-01'))->toBeFalse();
});

it('dapat mengambil daftar periode terkunci terbaru', function () {
    $cooperative = makeCooperativeForAccountingLockTest();
    $service = app(AccountingPeriodLockService::class);

    $service->lock($cooperative->id, 2026, 1);
    $service->lock($cooperative->id, 2026, 2);
    $service->lock($cooperative->id, 2025, 12);

    $locks = $service->getLockedPeriods($cooperative->id, 2);

    expect($locks)->toHaveCount(2);
    expect($locks->first()->period_year)->toBe(2026);
    expect($locks->first()->period_month)->toBe(2);
    expect($locks->last()->period_year)->toBe(2026);
    expect($locks->last()->period_month)->toBe(1);
});
