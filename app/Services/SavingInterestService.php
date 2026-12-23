<?php

namespace App\Services;

use App\Enums\SavingInterestBasis;
use App\Enums\SavingInterestPayout;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingInterestRun;
use App\Models\SavingTransaction;
use App\Support\SavingBalanceHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hitungan jasa (bunga) simpanan per bulan.
 */
class SavingInterestService
{
    /** PP 15/2009: jasa per anggota sampai batas ini per bulan bertarif 0%. */
    private const TAX_FREE_LIMIT = 240_000;

    /** Di atas batas, tarif ini dikenakan atas seluruh jasa bulan itu. */
    private const TAX_RATE = 0.10;

    /**
     * Hitung jasa satu bulan tanpa menyimpan apa pun.
     *
     * @return array{
     *     rows: list<array{account_id: int, member_id: int, saving_type: string, rate: float, basis_amount: float, gross: float, payout: string}>,
     *     members: array<int, array{name: string, number: ?string, gross: float, tax: float, net: float}>,
     *     tax_enabled: bool
     * }
     *
     * @throws \Exception
     */
    public function preview(int $cooperativeId, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        if ($end->isFuture()) {
            throw new \Exception("Bulan {$start->translatedFormat('F Y')} belum berakhir.");
        }

        $accounts = SavingAccount::query()
            ->where('cooperative_id', $cooperativeId)
            ->whereHas('savingType', fn ($type) => $type->where('interest_rate', '>', 0))
            ->with(['savingType', 'member:id,full_name,member_number'])
            ->orderBy('member_id')
            ->get();

        // Dari hari pertama bulan itu, karena saldo akhir hari pertama sudah memuat transaksi hari itu.
        $laterTransactions = SavingBalanceHistory::transactionsAfter($cooperativeId, $start->toDateString());

        $rows = [];
        $members = [];

        foreach ($accounts as $account) {
            $type = $account->savingType;
            $basisAmount = $this->basisAmount(
                $type->interest_basis,
                (float) $account->balance,
                $laterTransactions->get($account->id, collect()),
                $start,
                $end,
            );

            // Dibulatkan ke bawah ke rupiah penuh; round() lebih dulu untuk membuang galat pecahan.
            $gross = floor(round($basisAmount * (float) $type->interest_rate / 100 / 12, 4));

            if ($gross <= 0) {
                continue;
            }

            $rows[] = [
                'account_id' => $account->id,
                'member_id' => $account->member_id,
                'saving_type' => $type->name,
                'rate' => (float) $type->interest_rate,
                'basis_amount' => round($basisAmount, 2),
                'gross' => $gross,
                'payout' => $type->interest_payout->value,
            ];

            $members[$account->member_id] ??= [
                'name' => (string) $account->member?->full_name,
                'number' => $account->member?->member_number,
                'gross' => 0.0,
            ];
            $members[$account->member_id]['gross'] += $gross;
        }

        // Koperasi bisa mematikan potongan lewat pengaturan; bawaannya aktif.
        $taxEnabled = (bool) Cooperative::whereKey($cooperativeId)->value('withholds_saving_interest_tax');

        foreach ($members as &$member) {
            $member['tax'] = $taxEnabled && $member['gross'] > self::TAX_FREE_LIMIT ? floor($member['gross'] * self::TAX_RATE) : 0.0;
            $member['net'] = $member['gross'] - $member['tax'];
        }
        unset($member);

        return ['rows' => $rows, 'members' => $members, 'tax_enabled' => $taxEnabled];
    }

    /**
     * Tambahkan jasa ke saldo (atau catat pembayaran tunainya) dan buat jurnalnya.
     * Semuanya batal bila ada satu langkah yang gagal.
     *
     * @throws \Exception
     */
    public function process(int $cooperativeId, CarbonImmutable $month, ?int $processedBy = null): SavingInterestRun
    {
        $start = $month->startOfMonth();
        $alreadyProcessed = "Jasa simpanan {$start->translatedFormat('F Y')} sudah diproses.";

        try {
            return DB::transaction(function () use ($cooperativeId, $start, $processedBy, $alreadyProcessed): SavingInterestRun {
                if ($this->runFor($cooperativeId, $start)) {
                    throw new \Exception($alreadyProcessed);
                }

                $preview = $this->preview($cooperativeId, $start);

                if ($preview['rows'] === []) {
                    throw new \Exception('Tidak ada jasa simpanan untuk bulan ini.');
                }

                $rows = $this->withTax($preview['rows'], $preview['members']);

                $run = SavingInterestRun::create([
                    'cooperative_id' => $cooperativeId,
                    'period' => $start->toDateString(),
                    'total_gross' => array_sum(array_column($rows, 'gross')),
                    'total_tax' => array_sum(array_column($rows, 'tax')),
                    'total_net' => array_sum(array_column($rows, 'net')),
                    'details' => ['rows' => $rows, 'members' => $preview['members'], 'tax_enabled' => $preview['tax_enabled']],
                    'processed_by' => $processedBy,
                ]);

                $this->creditBalances($run, $rows, $start->endOfMonth());
                $this->createJournal($run, $rows, $start->endOfMonth());

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua pengurus menekan tombol bersamaan.
            throw new \Exception($alreadyProcessed);
        }
    }

    public function runFor(int $cooperativeId, CarbonImmutable $month): ?SavingInterestRun
    {
        return SavingInterestRun::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('period', $month->startOfMonth()->toDateString())
            ->first();
    }

    /**
     * Pajak dihitung per anggota, lalu dibagi ke rekeningnya; sisa pembulatan masuk rekening terakhir.
     */
    private function withTax(array $rows, array $members): array
    {
        $remaining = array_map(fn (array $member): float => $member['tax'], $members);
        $lastIndex = [];

        foreach ($rows as $index => $row) {
            $lastIndex[$row['member_id']] = $index;
        }

        foreach ($rows as $index => &$row) {
            $member = $members[$row['member_id']];
            $row['tax'] = $lastIndex[$row['member_id']] === $index
                ? $remaining[$row['member_id']]
                : floor($member['tax'] * $row['gross'] / $member['gross']);
            $remaining[$row['member_id']] -= $row['tax'];
            $row['net'] = $row['gross'] - $row['tax'];
        }
        unset($row);

        return $rows;
    }

    private function creditBalances(SavingInterestRun $run, array $rows, CarbonImmutable $date): void
    {
        $rows = array_filter($rows, fn (array $row): bool => $row['payout'] === SavingInterestPayout::ToBalance->value);

        if ($rows === []) {
            return;
        }

        $paymentMethodId = $this->internalPaymentMethodId($run->cooperative_id);

        foreach ($rows as $row) {
            $account = SavingAccount::lockForUpdate()->findOrFail($row['account_id']);
            $balance = (float) $account->balance;

            SavingTransaction::create([
                'cooperative_id' => $run->cooperative_id,
                'saving_account_id' => $account->id,
                'payment_method_id' => $paymentMethodId,
                'transaction_type' => 'jasa',
                'amount' => $row['net'],
                'balance_before' => $balance,
                'balance_after' => $balance + $row['net'],
                'confirmation_status' => 'confirmed',
                'processed_by' => $run->processed_by,
                'reference_number' => "JSA-{$run->cooperative_id}-{$date->format('Ym')}-{$account->id}",
                'transaction_date' => $date->toDateString(),
                'description' => "Jasa simpanan {$date->translatedFormat('F Y')}: Rp ".number_format($row['gross'], 0, ',', '.').', pajak Rp '.number_format($row['tax'], 0, ',', '.'),
            ]);

            $account->update([
                'balance' => $balance + $row['net'],
                'total_deposits' => $account->total_deposits + $row['net'],
            ]);
        }
    }

    /** Transaksi internal tetap wajib punya metode pembayaran. */
    private function internalPaymentMethodId(int $cooperativeId): int
    {
        $id = PaymentMethod::query()
            ->exceptInternalMethods()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->orderByRaw("CASE type WHEN 'other' THEN 1 WHEN 'cash' THEN 2 ELSE 3 END")
            ->value('id');

        return $id ?? throw new \Exception('Buat dulu satu metode pembayaran aktif untuk koperasi ini.');
    }

    private function createJournal(SavingInterestRun $run, array $rows, CarbonImmutable $date): void
    {
        // Kredit: saldo simpanan per akun, kas untuk yang dibayar tunai, dan utang pajak.
        $credits = [];

        foreach ($rows as $row) {
            $code = $row['payout'] === SavingInterestPayout::Cash->value
                ? '1101'
                : AutoJournalService::getAccountCodeForSavingType(strtolower($row['saving_type']));
            $credits[$code] = ($credits[$code] ?? 0) + $row['net'];
        }

        if ((float) $run->total_tax > 0) {
            $credits['2110'] = (float) $run->total_tax;
        }

        $lines = [['5201', (float) $run->total_gross, 0]];

        foreach ($credits as $code => $amount) {
            $lines[] = [(string) $code, 0, $amount];
        }

        $accounts = ChartOfAccount::whereIn('code', array_column($lines, 0))->get()->keyBy('code');
        $label = "Jasa Simpanan {$date->translatedFormat('F Y')}";

        $journal = JournalEntry::create([
            'cooperative_id' => $run->cooperative_id,
            'journal_date' => $date->toDateString(),
            'description' => $label,
            'journal_type' => 'auto',
            'reference_type' => SavingInterestRun::class,
            'reference_id' => $run->id,
            'status' => 'draft',
            'notes' => "Jurnal otomatis dari proses jasa simpanan #{$run->id}",
        ]);

        foreach ($lines as $order => [$code, $debit, $credit]) {
            $account = $accounts->get($code)
                ?? throw new \Exception("Akun {$code} belum ada di daftar akun.");

            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id,
                'chart_of_account_id' => $account->id,
                'debit_amount' => $debit,
                'credit_amount' => $credit,
                'description' => $label,
                'order' => $order,
            ]);
        }
    }

    private function basisAmount(
        SavingInterestBasis $basis,
        float $currentBalance,
        Collection $transactions,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): float {
        if ($basis === SavingInterestBasis::MonthEnd) {
            return SavingBalanceHistory::balanceAt($currentBalance, $transactions, $end->toDateString());
        }

        $dailyBalances = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $dailyBalances[] = SavingBalanceHistory::balanceAt($currentBalance, $transactions, $day->toDateString());
        }

        return $basis === SavingInterestBasis::LowestBalance
            ? min($dailyBalances)
            : array_sum($dailyBalances) / count($dailyBalances);
    }
}
