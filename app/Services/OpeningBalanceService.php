<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class OpeningBalanceService
{
    public function __construct(
        protected FinancialReportService $financialReportService,
        protected AccountingPeriodLockService $periodLockService,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function openingBalanceRowsAreBalanced(array $rows): bool
    {
        [$totalDebit, $totalCredit] = self::sumOpeningBalanceRows($rows);

        return abs($totalDebit - $totalCredit) <= 0.01;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function openingBalanceRowsHaveEntries(array $rows): bool
    {
        return collect($rows)->contains(function (array $row): bool {
            if (empty($row['account_id'])) {
                return false;
            }

            $debit = (float) ($row['debit_amount'] ?? 0);
            $credit = (float) ($row['credit_amount'] ?? 0);

            return $debit > 0 || $credit > 0;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{0: float, 1: float}
     */
    public static function sumOpeningBalanceRows(array $rows): array
    {
        $totalDebit = (float) collect($rows)->sum(fn (array $row): float => (float) ($row['debit_amount'] ?? 0));
        $totalCredit = (float) collect($rows)->sum(fn (array $row): float => (float) ($row['credit_amount'] ?? 0));

        return [$totalDebit, $totalCredit];
    }

    /**
     * @return array<int, string>
     */
    public function activeAccountOptions(int $cooperativeId): array
    {
        return ChartOfAccount::forCooperative($cooperativeId)
            ->where('is_active', true)
            ->orderBy('account_type')
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (ChartOfAccount $account): array => [
                $account->id => "{$account->code} - {$account->name} ({$account->account_type_label})",
            ])
            ->all();
    }

    /**
     * Create draft opening-balance journal from manual admin input.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function createManual(
        int $cooperativeId,
        string $openingBalanceDate,
        string $description,
        array $rows,
    ): JournalEntry {
        if (! self::openingBalanceRowsHaveEntries($rows)) {
            throw new RuntimeException('Tambahkan minimal satu akun dengan saldo debit atau kredit.');
        }

        $accountIds = collect($rows)->pluck('account_id')->filter()->map(fn (mixed $id): int => (int) $id);

        if ($accountIds->duplicates()->isNotEmpty()) {
            throw new RuntimeException('Satu akun hanya boleh diisi satu kali. Gabungkan nilainya dalam satu baris.');
        }

        if (! self::openingBalanceRowsAreBalanced($rows)) {
            [$totalDebit, $totalCredit] = self::sumOpeningBalanceRows($rows);

            throw new RuntimeException(
                'Total debit ('.number_format($totalDebit, 0, ',', '.').') harus sama dengan total kredit ('.number_format($totalCredit, 0, ',', '.').').'
            );
        }

        $this->periodLockService->assertUnlocked(
            $cooperativeId,
            $openingBalanceDate,
            'Pembuatan saldo awal'
        );

        $existingOpeningBalance = JournalEntry::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('journal_type', 'opening_balance')
            ->where('journal_date', $openingBalanceDate)
            ->where('status', 'posted')
            ->first();

        if ($existingOpeningBalance) {
            throw new RuntimeException(
                "Sudah ada jurnal saldo awal untuk tanggal {$openingBalanceDate} ({$existingOpeningBalance->journal_number}). Silakan hapus atau reverse jurnal tersebut terlebih dahulu jika ingin membuat saldo awal baru."
            );
        }

        return DB::transaction(function () use ($cooperativeId, $openingBalanceDate, $description, $rows): JournalEntry {
            $journalEntry = JournalEntry::query()->create([
                'cooperative_id' => $cooperativeId,
                'journal_date' => $openingBalanceDate,
                'description' => $description,
                'journal_type' => 'opening_balance',
                'status' => 'draft',
                'notes' => 'Jurnal Saldo Awal - Input manual oleh admin',
            ]);

            foreach ($rows as $index => $balance) {
                if (empty($balance['account_id'])) {
                    continue;
                }

                $debitAmount = (float) ($balance['debit_amount'] ?? 0);
                $creditAmount = (float) ($balance['credit_amount'] ?? 0);

                if ($debitAmount == 0 && $creditAmount == 0) {
                    continue;
                }

                JournalEntryDetail::query()->create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $balance['account_id'],
                    'debit_amount' => $debitAmount,
                    'credit_amount' => $creditAmount,
                    'description' => $balance['description'] ?? 'Saldo Awal',
                    'order' => $index,
                ]);
            }

            return $journalEntry->fresh();
        });
    }

    /**
     * Generate opening balance for new year from previous year ending balance
     *
     * @throws \Exception
     */
    public function generateOpeningBalanceFromPreviousYear(int $cooperativeId, int $newYear): JournalEntry
    {
        return DB::transaction(function () use ($cooperativeId, $newYear) {
            $previousYear = $newYear - 1;
            $endDatePreviousYear = Carbon::create($previousYear, 12, 31);
            $startDateNewYear = Carbon::create($newYear, 1, 1);

            // Check if opening balance already exists for this date
            $existingOpeningBalance = JournalEntry::where('cooperative_id', $cooperativeId)
                ->where('journal_type', 'opening_balance')
                ->where('journal_date', $startDateNewYear->format('Y-m-d'))
                ->where('status', 'posted')
                ->first();

            if ($existingOpeningBalance) {
                throw new \Exception("Saldo awal untuk tanggal {$startDateNewYear->format('d/m/Y')} sudah ada ({$existingOpeningBalance->journal_number}). Silakan hapus atau reverse jurnal tersebut terlebih dahulu.");
            }

            // Get all Balance Sheet accounts (Asset, Liability, Equity) for this cooperative
            $balanceSheetAccounts = ChartOfAccount::forCooperative($cooperativeId)
                ->where('is_active', true)
                ->whereIn('account_type', ['asset', 'liability', 'equity'])
                ->orderBy('code')
                ->get();

            if ($balanceSheetAccounts->isEmpty()) {
                throw new \Exception('Tidak ada akun Balance Sheet yang ditemukan.');
            }

            // Create journal entry
            $journalEntry = new JournalEntry;
            $journalEntry->cooperative_id = $cooperativeId;
            $journalEntry->journal_date = $startDateNewYear->format('Y-m-d');
            $journalEntry->description = "Saldo Awal Tahun {$newYear} (dari saldo akhir {$previousYear})";
            $journalEntry->journal_type = 'opening_balance';
            $journalEntry->status = 'draft';
            $journalEntry->notes = "Jurnal Saldo Awal - Generate otomatis dari saldo akhir {$endDatePreviousYear->format('d/m/Y')}";
            $journalEntry->save();

            $totalDebit = 0;
            $totalCredit = 0;
            $accountCount = 0;
            $order = 0;

            // Get ending balance for each account
            foreach ($balanceSheetAccounts as $account) {
                // Get account balance at end of previous year (31 December)
                $balance = $this->financialReportService->getAccountBalance(
                    $cooperativeId,
                    $account->id,
                    $endDatePreviousYear
                );

                // Calculate net balance based on normal balance
                $netBalance = 0;
                if ($account->normal_balance === 'debit') {
                    $netBalance = $balance['debit'] - $balance['credit'];
                } else {
                    $netBalance = $balance['credit'] - $balance['debit'];
                }

                // Skip accounts with zero balance
                if (abs($netBalance) < 0.01) {
                    continue;
                }

                // Create journal detail
                $detail = new JournalEntryDetail;
                $detail->journal_entry_id = $journalEntry->id;
                $detail->chart_of_account_id = $account->id;
                $detail->description = "Saldo Awal {$account->code} - {$account->name}";
                $detail->order = $order++;

                if ($account->normal_balance === 'debit') {
                    // Debit account: if positive, debit; if negative, credit
                    if ($netBalance > 0) {
                        $detail->debit_amount = $netBalance;
                        $detail->credit_amount = 0;
                        $totalDebit += $netBalance;
                    } else {
                        $detail->debit_amount = 0;
                        $detail->credit_amount = abs($netBalance);
                        $totalCredit += abs($netBalance);
                    }
                } else {
                    // Credit account: if positive, credit; if negative, debit
                    if ($netBalance > 0) {
                        $detail->debit_amount = 0;
                        $detail->credit_amount = $netBalance;
                        $totalCredit += $netBalance;
                    } else {
                        $detail->debit_amount = abs($netBalance);
                        $detail->credit_amount = 0;
                        $totalDebit += abs($netBalance);
                    }
                }

                $detail->save();
                $accountCount++;
            }

            // Validate: Total debit must equal total credit
            if (abs($totalDebit - $totalCredit) > 0.01) {
                $journalEntry->delete();
                throw new \Exception('Jurnal tidak seimbang. Total Debit: '.number_format($totalDebit, 2, ',', '.').' vs Total Credit: '.number_format($totalCredit, 2, ',', '.').'. Selisih: '.number_format(abs($totalDebit - $totalCredit), 2, ',', '.'));
            }

            // If no accounts with balance, delete journal entry
            if ($accountCount === 0) {
                $journalEntry->delete();
                throw new \Exception("Tidak ada akun dengan saldo pada tanggal {$endDatePreviousYear->format('d/m/Y')}.");
            }

            Log::info("OpeningBalanceService: Generated opening balance for cooperative {$cooperativeId}, year {$newYear}. Accounts: {$accountCount}, Total: ".number_format($totalDebit, 0, ',', '.'));

            return $journalEntry->fresh();
        });
    }

    /**
     * Get previous year ending balances for reference
     */
    public function getPreviousYearEndingBalances(int $cooperativeId, int $newYear): array
    {
        $previousYear = $newYear - 1;
        $endDatePreviousYear = Carbon::create($previousYear, 12, 31);

        // Get all Balance Sheet accounts for this cooperative
        $balanceSheetAccounts = ChartOfAccount::forCooperative($cooperativeId)
            ->where('is_active', true)
            ->whereIn('account_type', ['asset', 'liability', 'equity'])
            ->orderBy('code')
            ->get();

        $balances = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($balanceSheetAccounts as $account) {
            $balance = $this->financialReportService->getAccountBalance(
                $cooperativeId,
                $account->id,
                $endDatePreviousYear
            );

            // Calculate net balance
            $netBalance = 0;
            if ($account->normal_balance === 'debit') {
                $netBalance = $balance['debit'] - $balance['credit'];
            } else {
                $netBalance = $balance['credit'] - $balance['debit'];
            }

            // Skip zero balances
            if (abs($netBalance) < 0.01) {
                continue;
            }

            $debitAmount = 0;
            $creditAmount = 0;

            if ($account->normal_balance === 'debit') {
                if ($netBalance > 0) {
                    $debitAmount = $netBalance;
                } else {
                    $creditAmount = abs($netBalance);
                }
            } else {
                if ($netBalance > 0) {
                    $creditAmount = $netBalance;
                } else {
                    $debitAmount = abs($netBalance);
                }
            }

            $balances[] = [
                'account_id' => $account->id,
                'account_code' => $account->code,
                'account_name' => $account->name,
                'account_type' => $account->account_type,
                'normal_balance' => $account->normal_balance,
                'debit_amount' => $debitAmount,
                'credit_amount' => $creditAmount,
                'net_balance' => $netBalance,
            ];

            $totalDebit += $debitAmount;
            $totalCredit += $creditAmount;
        }

        return [
            'previous_year' => $previousYear,
            'end_date' => $endDatePreviousYear->format('Y-m-d'),
            'end_date_formatted' => $endDatePreviousYear->format('d/m/Y'),
            'accounts' => $balances,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'is_balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }
}
