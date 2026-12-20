<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\JournalEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('membuat jurnal pembalik dengan tanggal sama seperti jurnal asli', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Reverse Date',
        'slug' => 'koperasi-reverse-date',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $debitAccount = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $creditAccount = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3103',
        'name' => 'Hibah',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $originalDate = '2026-02-10';

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => $originalDate,
        'description' => 'Jurnal uji reverse',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $debitAccount->id,
        'debit_amount' => 100_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $creditAccount->id,
        'debit_amount' => 0,
        'credit_amount' => 100_000,
        'order' => 1,
    ]);

    app(JournalEntryService::class)->post($journal->fresh());

    $reverseJournal = app(JournalEntryService::class)->reverse($journal->fresh(), 'Koreksi uji');

    expect($reverseJournal->journal_date->format('Y-m-d'))->toBe($originalDate)
        ->and($journal->fresh()->status)->toBe('posted')
        ->and($journal->fresh()->reversed_at)->not->toBeNull()
        ->and($journal->fresh()->display_status)->toBe('reversed');
});
