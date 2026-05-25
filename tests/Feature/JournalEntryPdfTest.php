<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('menampilkan PDF jurnal untuk user koperasi yang benar', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi PDF Test',
        'slug' => 'koperasi-pdf-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $debit = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $credit = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal Anggota',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-01',
        'description' => 'Jurnal uji cetak PDF',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $debit->id,
        'debit_amount' => 1000000,
        'credit_amount' => 0,
        'order' => 1,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $credit->id,
        'debit_amount' => 0,
        'credit_amount' => 1000000,
        'order' => 2,
    ]);

    $response = $this->actingAs($user)
        ->get(route('journal-entries.pdf', $journal));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
});

it('menolak akses PDF jurnal milik koperasi lain', function (): void {
    $cooperative1 = Cooperative::create([
        'name' => 'Koperasi A',
        'slug' => 'koperasi-a',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cooperative2 = Cooperative::create([
        'name' => 'Koperasi B',
        'slug' => 'koperasi-b',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $userFromCoop1 = User::factory()->create(['cooperative_id' => $cooperative1->id]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative2->id,
        'journal_date' => '2026-05-01',
        'description' => 'Jurnal koperasi B',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $response = $this->actingAs($userFromCoop1)
        ->get(route('journal-entries.pdf', $journal));

    $response->assertForbidden();
});

it('menolak akses PDF untuk guest', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Guest',
        'slug' => 'koperasi-guest',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-01',
        'description' => 'Jurnal guest',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $response = $this->get(route('journal-entries.pdf', $journal));

    $response->assertRedirect(route('login'));
});
