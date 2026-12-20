<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ShuPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('melaporkan jurnal reversed lama dan periode SHU berpajak estimasi tanpa mengubah data', function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Audit', 'slug' => 'koperasi-audit', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $original = JournalEntry::create([
        'cooperative_id' => $cooperative->id, 'journal_date' => '2026-02-01', 'journal_type' => 'general',
        'status' => 'reversed', 'description' => 'Asli lama',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $original->id, 'chart_of_account_id' => ChartOfAccount::where('code', '1101')->value('id'),
        'debit_amount' => 250_000, 'credit_amount' => 0,
    ]);
    JournalEntry::create([
        'cooperative_id' => $cooperative->id, 'journal_date' => '2026-02-01', 'journal_type' => 'general',
        'status' => 'posted', 'description' => 'Pembalik lama',
        'reference_type' => 'journal_entry', 'reference_id' => $original->id,
    ]);

    ShuPeriod::create([
        'cooperative_id' => $cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
        'shu_before_tax' => 1_000_000, 'tax_amount' => 5_000, 'shu_amount' => 995_000, 'status' => 'distributed',
    ]);

    $this->artisan('accounting:audit-integrity')
        ->expectsOutputToContain('SALAH: hanya pembalik terhitung')
        ->expectsOutputToContain('pajak estimasi')
        ->assertSuccessful();

    expect($original->fresh()->status)->toBe('reversed');
});
