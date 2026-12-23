<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\AccountingPeriodLockService;
use App\Services\AutoJournalService;
use App\Services\JournalEntryService;
use App\Services\ShuCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Pembalik', 'slug' => 'koperasi-uji-pembalik', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->journal = function (array $attributes = []): JournalEntry {
        $journal = JournalEntry::create([
            'cooperative_id' => $this->cooperative->id, 'journal_date' => '2026-03-01', 'journal_type' => 'auto',
            'status' => 'posted', 'posted_at' => now(), 'description' => 'Asli',
            ...$attributes,
        ]);

        foreach (['1101' => [100_000, 0], '4205' => [0, 100_000]] as $code => [$debit, $credit]) {
            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id, 'chart_of_account_id' => ChartOfAccount::where('code', $code)->value('id'),
                'debit_amount' => $debit, 'credit_amount' => $credit,
            ]);
        }

        return $journal;
    };
});

it('menautkan pembalik manual ke jurnal asli lewat reversal_of_id', function (): void {
    $original = ($this->journal)();

    $reversal = app(JournalEntryService::class)->reverse($original->fresh());

    expect($reversal->reversal_of_id)->toBe($original->id)
        ->and($reversal->isReversal())->toBeTrue()
        ->and($original->fresh()->reversal->id)->toBe($reversal->id)
        ->and(JournalEntry::originals()->pluck('id')->all())->toBe([$original->id]);
});

it('pembalik otomatis tertaut, menandai asli sudah dibalik, dan tidak bisa dibalik manual lagi', function (): void {
    $original = ($this->journal)(['reference_type' => 'App\\Models\\Loan', 'reference_id' => 77, 'notes' => null]);

    $helper = new ReflectionMethod(AutoJournalService::class, 'createReversalOf');
    $reversal = $helper->invoke(null, $original, [
        'cooperative_id' => $this->cooperative->id, 'journal_date' => '2026-03-01', 'description' => 'Pembalikan: Asli',
        'journal_type' => 'auto', 'reference_type' => 'App\\Models\\Loan', 'reference_id' => 77, 'status' => 'draft',
    ]);

    $original->refresh();

    expect($reversal->reversal_of_id)->toBe($original->id)
        ->and($reversal->details)->toHaveCount(2)
        ->and((float) $reversal->details->firstWhere('credit_amount', '>', 0)->credit_amount)->toBe(100_000.0)
        ->and($original->reversed_at)->not->toBeNull()
        ->and($original->canBeReversed())->toBeFalse()
        ->and(fn () => app(JournalEntryService::class)->reverse($original))->toThrow(Exception::class);
});

it('migrasi mengisi reversal_of_id dari penanda teks lama tanpa bergantung pada catatan jurnal asli kosong', function (): void {
    $original = ($this->journal)(['reference_type' => 'App\\Models\\Loan', 'reference_id' => 5, 'notes' => null]);
    $legacy = ($this->journal)([
        'reference_type' => 'App\\Models\\Loan', 'reference_id' => 5, 'status' => 'draft',
        'notes' => 'Pembalikan jurnal otomatis dari pinjaman #L-1',
    ]);

    $migration = require database_path('migrations/2026_12_20_100000_add_reversal_of_id_to_journal_entries_table.php');
    $migration->down();
    $migration->up();

    expect($legacy->fresh()->reversal_of_id)->toBe($original->id)
        ->and($original->fresh()->reversal_of_id)->toBeNull()
        ->and($original->fresh()->reversed_at)->not->toBeNull();
});

it('membukukan pembalik pada hari ini ketika periode jurnal asli sudah dikunci', function (): void {
    $original = ($this->journal)(['journal_date' => '2026-01-15']);

    app(AccountingPeriodLockService::class)->lock($this->cooperative->id, 2026, 1);

    $reversal = app(JournalEntryService::class)->reverse($original->fresh());

    expect($reversal->journal_date->toDateString())->toBe(now()->toDateString())
        ->and($reversal->status)->toBe('posted')
        ->and($original->fresh()->reversed_at)->not->toBeNull();
});

it('menolak membalik jurnal draft dan menyarankan menghapusnya', function (): void {
    $draft = ($this->journal)(['status' => 'draft', 'posted_at' => null]);

    expect(fn () => app(JournalEntryService::class)->reverse($draft))->toThrow(Exception::class, 'Hapus saja');
});

it('mengunci jurnal posted: isi tidak bisa diubah, dihapus, dan barisnya tidak bisa diedit', function (): void {
    $posted = ($this->journal)();

    expect(fn () => $posted->update(['description' => 'Diubah']))->toThrow(RuntimeException::class)
        ->and(fn () => $posted->delete())->toThrow(RuntimeException::class)
        ->and(fn () => $posted->details()->first()->update(['description' => 'x']))->toThrow(RuntimeException::class);

    $posted->fresh()->update(['notes' => 'Catatan boleh']);

    expect($posted->fresh()->notes)->toBe('Catatan boleh');
});

it('menunda penutupan buku dan hitung SHU selama masih ada jurnal draft di periode', function (): void {
    ($this->journal)(['status' => 'draft', 'posted_at' => null, 'journal_date' => '2026-05-01']);

    expect(fn () => app(JournalEntryService::class)->generateClosingEntries($this->cooperative->id, '2026-01-01', '2026-12-31'))
        ->toThrow(Exception::class, 'jurnal draft')
        ->and(fn () => app(ShuCalculationService::class)->calculateShu($this->cooperative->id, 2026, '2026-01-01', '2026-12-31'))
        ->toThrow(Exception::class, 'jurnal draft');
});
