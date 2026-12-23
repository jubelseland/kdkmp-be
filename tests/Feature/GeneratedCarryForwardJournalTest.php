<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\JournalEntryService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-saldo-'.uniqid(), 'name' => 'Koperasi Saldo',
        'type' => CooperativeType::Umum, 'status' => 'active',
    ]);

    $this->journal = function (?string $notes): JournalEntry {
        $journal = JournalEntry::create([
            'cooperative_id' => $this->cooperative->id, 'journal_date' => '2026-01-01',
            'journal_type' => 'opening_balance', 'status' => 'draft', 'description' => 'Saldo awal', 'notes' => $notes,
        ]);

        foreach (['1101' => [1000, 0], '3101' => [0, 1000]] as $code => [$debit, $credit]) {
            $account = ChartOfAccount::create([
                'cooperative_id' => $this->cooperative->id, 'code' => $code.uniqid(), 'name' => 'Akun '.$code,
                'account_type' => $debit ? 'asset' : 'equity', 'normal_balance' => $debit ? 'debit' : 'credit',
                'category' => $debit ? 'Aset Lancar' : 'Ekuitas', 'is_active' => true,
            ]);
            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id, 'chart_of_account_id' => $account->id,
                'debit_amount' => $debit, 'credit_amount' => $credit,
            ]);
        }

        return $journal;
    };
});

it('tidak lagi menjadwalkan pembuatan saldo awal tahunan', function (): void {
    $commands = collect(app(Schedule::class)->events())->map->command->implode(' ');

    expect($commands)->toContain('journal:generate-closing-entries')
        ->not->toContain('journal:generate-opening-balance');
});

it('menolak posting jurnal saldo awal otomatis yang tersisa', function (): void {
    $journal = ($this->journal)('Jurnal Saldo Awal - Generate otomatis dari saldo akhir 31/12/2025');

    expect(fn () => app(JournalEntryService::class)->post($journal))->toThrow(Exception::class, 'dua kali')
        ->and($journal->fresh()->status)->toBe('draft');
});

it('tetap mengizinkan posting saldo awal manual', function (): void {
    $journal = ($this->journal)('Jurnal Saldo Awal - Input manual oleh admin');

    app(JournalEntryService::class)->post($journal);

    expect($journal->fresh()->status)->toBe('posted');
});

it('melaporkan jurnal saldo awal otomatis lewat audit', function (): void {
    $journal = ($this->journal)('Jurnal Saldo Awal - Generate otomatis dari saldo akhir 31/12/2025');

    $this->artisan('accounting:audit-integrity')
        ->expectsOutputToContain($journal->journal_number)
        ->assertSuccessful();
});
