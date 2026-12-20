<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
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
        'name' => 'Koperasi Uji Rugi', 'slug' => 'koperasi-uji-rugi', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->post = function (string $date, array $lines): void {
        $journal = JournalEntry::create([
            'cooperative_id' => $this->cooperative->id, 'journal_date' => $date, 'journal_type' => 'general',
            'status' => 'posted', 'description' => 'Uji', 'posted_at' => now(),
        ]);

        foreach ($lines as $code => [$debit, $credit]) {
            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id, 'chart_of_account_id' => ChartOfAccount::where('code', $code)->value('id'),
                'debit_amount' => $debit, 'credit_amount' => $credit,
            ]);
        }
    };

    $this->calculate = fn () => app(ShuCalculationService::class)->calculateShu($this->cooperative->id, 2026, '2026-01-01', '2026-12-31');
});

it('mengurangi SHU tahun berjalan dengan rugi tahun lalu yang belum tertutup', function (): void {
    ($this->post)('2025-06-01', ['5201' => [3_000_000, 0], '1101' => [0, 3_000_000]]); // rugi 3 juta, belum ditutup
    ($this->post)('2026-06-01', ['1101' => [10_000_000, 0], '4205' => [0, 10_000_000], '5210' => [100_000, 0], '2110' => [0, 100_000]]);

    $period = ($this->calculate)();

    expect((float) $period->shu_before_tax)->toBe(10_000_000.0)
        ->and((float) $period->tax_amount)->toBe(100_000.0)
        ->and((float) $period->prior_loss_offset)->toBe(3_000_000.0)
        ->and((float) $period->shu_amount)->toBe(6_900_000.0);
});

it('mengurangi juga rugi tahun lalu yang sudah ditutup ke akun SHU', function (): void {
    // Jurnal penutup rugi: debit 3106 (saldo SHU negatif), kredit ikhtisar.
    ($this->post)('2025-12-31', ['3106' => [2_000_000, 0], '3108' => [0, 2_000_000]]);
    ($this->post)('2026-06-01', ['1101' => [10_000_000, 0], '4205' => [0, 10_000_000], '5210' => [100_000, 0], '2110' => [0, 100_000]]);

    $period = ($this->calculate)();

    expect((float) $period->prior_loss_offset)->toBe(2_000_000.0)
        ->and((float) $period->shu_amount)->toBe(7_900_000.0);
});

it('hanya mengurangi sebesar laba bila rugi lama lebih besar, sisanya tetap terbawa', function (): void {
    ($this->post)('2025-06-01', ['5201' => [20_000_000, 0], '1101' => [0, 20_000_000]]);
    ($this->post)('2026-06-01', ['1101' => [10_000_000, 0], '4205' => [0, 10_000_000], '5210' => [100_000, 0], '2110' => [0, 100_000]]);

    $period = ($this->calculate)();

    expect((float) $period->prior_loss_offset)->toBe(9_900_000.0)
        ->and((float) $period->shu_amount)->toBe(0.0);
});

it('tidak mengurangi apa pun bila tahun lalu tidak rugi atau tahun berjalan rugi', function (): void {
    ($this->post)('2026-06-01', ['5201' => [1_000_000, 0], '1101' => [0, 1_000_000]]);

    $period = ($this->calculate)();

    expect((float) $period->prior_loss_offset)->toBe(0.0)
        ->and((float) $period->shu_amount)->toBe(-1_000_000.0);
});
