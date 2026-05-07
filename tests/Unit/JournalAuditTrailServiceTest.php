<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\JournalAuditTrailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('mencatat audit trail jurnal ke activity log', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Audit',
        'slug' => 'koperasi-audit',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $debitAccount = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1111',
        'name' => 'Kas Audit',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $creditAccount = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal Audit',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-03-10',
        'description' => 'Jurnal untuk audit trail',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $debitAccount->id,
        'debit_amount' => 200000,
        'credit_amount' => 0,
        'description' => 'Debit Audit',
        'order' => 0,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $creditAccount->id,
        'debit_amount' => 0,
        'credit_amount' => 200000,
        'description' => 'Kredit Audit',
        'order' => 1,
    ]);

    $service = app(JournalAuditTrailService::class);
    $snapshot = $service->snapshot($journal->fresh());

    $service->log(
        event: 'created',
        journalEntry: $journal,
        before: null,
        after: $snapshot,
        meta: ['source' => 'unit_test'],
    );

    $activity = Activity::query()
        ->where('log_name', 'journal_audit')
        ->where('subject_type', $journal->getMorphClass())
        ->where('subject_id', $journal->id)
        ->where('event', 'created')
        ->latest('id')
        ->first();

    expect($activity)->not()->toBeNull();
    expect($activity->description)->toBe('Audit jurnal: created');
    expect($activity->getExtraProperty('after.journal_number'))->toBe($journal->journal_number);
    expect($activity->getExtraProperty('after.details.0.debit_amount'))->toEqual(200000.0);
});
