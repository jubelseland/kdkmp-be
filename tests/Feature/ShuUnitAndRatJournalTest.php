<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\Member;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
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
        'name' => 'Koperasi Uji SHU Unit', 'slug' => 'koperasi-uji-shu-unit', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->account = fn (string $code): int => ChartOfAccount::where('code', $code)->value('id');
});

it('membagi pot Jasa Usaha per unit menurut laba kotor dan memisahkan porsi non anggota', function (): void {
    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => '2026-03-01', 'journal_type' => 'general',
        'status' => 'posted', 'description' => 'Uji', 'posted_at' => now(),
    ]);

    foreach ([
        ['1101', 1_300_000, 0], ['4101', 0, 600_000], ['4102', 0, 400_000], ['4109', 0, 300_000],
        ['5101', 500_000, 0], ['1111', 0, 500_000],
    ] as [$code, $debit, $credit]) {
        JournalEntryDetail::create([
            'journal_entry_id' => $journal->id, 'chart_of_account_id' => ($this->account)($code),
            'debit_amount' => $debit, 'credit_amount' => $credit,
        ]);
    }

    $period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
        'shu_amount' => 1_000_000, 'status' => 'calculated',
    ]);

    $weights = (new ReflectionMethod(ShuDistributionService::class, 'businessUnitWeights'))
        ->invoke(new ShuDistributionService, $period);

    // Laba kotor dagang 500rb (non anggota 40% = 200rb), simpan pinjam 300rb, total 800rb.
    expect($weights['perdagangan'])->toEqualWithDelta(0.375, 0.0001)
        ->and($weights['simpan_pinjam'])->toEqualWithDelta(0.375, 0.0001)
        ->and($weights['non_member'])->toEqualWithDelta(0.25, 0.0001);
});

it('memakai dasar gabungan lama bila belum ada laba kotor per unit', function (): void {
    $period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
        'shu_amount' => 1_000_000, 'status' => 'calculated',
    ]);

    $weights = (new ReflectionMethod(ShuDistributionService::class, 'businessUnitWeights'))
        ->invoke(new ShuDistributionService, $period);

    expect($weights)->toBeNull();
});

it('jurnal pembagian memakai tanggal RAT, mengkredit utang SHU sebesar yang dibagikan, dan sisanya ke cadangan', function (): void {
    $period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31', 'rat_date' => '2027-03-15',
        'shu_amount' => 1_000_000, 'status' => 'distributed',
    ]);

    // Pengaturan bawaan memetakan Jasa Usaha dan Jasa Modal ke 2101; jurnal harus tetap lewat utang SHU anggota.
    foreach ([
        ['jasa_usaha', 'Anggota Berjasa', '2101', 500_000],
        ['jasa_modal', 'Anggota Penyimpan', '2101', 300_000],
        ['cadangan_umum', 'Dana Cadangan Umum', '3104', 200_000],
    ] as $order => [$code, $name, $account, $amount]) {
        $period->allocations()->create([
            'chart_of_account_id' => ($this->account)($account), 'allocation_name' => $name, 'allocation_code' => $code,
            'allocation_type' => 'wajib', 'percentage' => $amount / 10_000, 'amount' => $amount, 'is_active' => true, 'order' => $order,
        ]);
    }

    foreach ([400_000, 300_000] as $total) {
        ShuDistribution::create([
            'cooperative_id' => $this->cooperative->id, 'shu_period_id' => $period->id,
            'member_id' => Member::create([
                'cooperative_id' => $this->cooperative->id, 'full_name' => 'Anggota '.uniqid(), 'member_number' => 'M-'.uniqid(),
                'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
            ])->id,
            'jasa_modal_amount' => 0, 'jasa_usaha_amount' => $total, 'total_amount' => $total, 'status' => 'pending',
        ]);
    }

    $journal = app(ShuJournalService::class)->createDistributionJournal($period);

    $credits = $journal->details()->with('chartOfAccount')->get()
        ->where('credit_amount', '>', 0)
        ->groupBy(fn ($detail) => $detail->chartOfAccount->code)
        ->map(fn ($rows) => (float) $rows->sum('credit_amount'))
        ->all();

    expect($journal->journal_date->toDateString())->toBe('2027-03-15')
        ->and($credits)->toBe(['3104' => 300_000.0, '2117' => 700_000.0])
        ->and($credits)->not->toHaveKey('2101')
        ->and(ShuJournalService::payableAccountCodeForPeriod($period))->toBe('2117');
});
