<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ShuPeriod;
use App\Services\ShuCalculationService;
use App\Services\ShuDistributionService;
use App\Services\ShuJournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji SHU',
        'slug' => 'koperasi-uji-shu',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->postJournal = function (string $date, array $lines): void {
        $journal = JournalEntry::create([
            'cooperative_id' => $this->cooperative->id,
            'journal_date' => $date,
            'journal_type' => 'general',
            'status' => 'posted',
            'description' => 'Uji',
            'posted_at' => now(),
        ]);

        foreach ($lines as $code => [$debit, $credit]) {
            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id,
                'chart_of_account_id' => ChartOfAccount::where('code', $code)->value('id'),
                'debit_amount' => $debit,
                'credit_amount' => $credit,
            ]);
        }
    };
});

it('menolak hitung SHU ketika laba tetapi beban pajak belum dijurnal', function (): void {
    ($this->postJournal)('2026-03-01', ['1101' => [10_000_000, 0], '4205' => [0, 10_000_000]]);

    expect(fn () => app(ShuCalculationService::class)->calculateShu($this->cooperative->id, 2026, '2026-01-01', '2026-12-31'))
        ->toThrow(Exception::class, 'Beban pajak');

    expect(ShuPeriod::query()->count())->toBe(0);
});

it('menghitung SHU memakai pajak dari jurnal 5210 yang sudah diposting', function (): void {
    ($this->postJournal)('2026-03-01', ['1101' => [10_000_000, 0], '4205' => [0, 10_000_000]]);
    ($this->postJournal)('2026-12-30', ['5210' => [500_000, 0], '2110' => [0, 500_000]]);

    $period = app(ShuCalculationService::class)->calculateShu($this->cooperative->id, 2026, '2026-01-01', '2026-12-31');

    expect((float) $period->shu_before_tax)->toBe(10_000_000.0)
        ->and((float) $period->tax_amount)->toBe(500_000.0)
        ->and((float) $period->shu_amount)->toBe(9_500_000.0);
});

it('mengizinkan hitung SHU rugi tanpa pajak tetapi menolak membagikannya', function (): void {
    ($this->postJournal)('2026-03-01', ['5214' => [3_000_000, 0], '1101' => [0, 3_000_000]]);

    $period = app(ShuCalculationService::class)->calculateShu($this->cooperative->id, 2026, '2026-01-01', '2026-12-31');

    expect((float) $period->tax_amount)->toBe(0.0)
        ->and((float) $period->shu_amount)->toBe(-3_000_000.0);

    $period->update(['status' => 'calculated']);

    expect(fn () => app(ShuDistributionService::class)->preview($period->fresh()))
        ->toThrow(Exception::class, 'negatif');
});

it('menolak membuat jurnal pembagian untuk SHU nol atau negatif', function (): void {
    $period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2026,
        'period_start_date' => '2026-01-01',
        'period_end_date' => '2026-12-31',
        'shu_amount' => -1_000,
        'status' => 'distributed',
    ]);

    expect(fn () => app(ShuJournalService::class)->createDistributionJournal($period))
        ->toThrow(Exception::class, 'negatif');
});
