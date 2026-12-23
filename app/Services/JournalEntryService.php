<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Support\AccountCodes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class JournalEntryService
{
    private AccountingPeriodLockService $periodLockService;

    private JournalAuditTrailService $auditTrailService;

    public function __construct(?AccountingPeriodLockService $periodLockService = null, ?JournalAuditTrailService $auditTrailService = null)
    {
        $this->periodLockService = $periodLockService ?? new AccountingPeriodLockService;
        $this->auditTrailService = $auditTrailService ?? new JournalAuditTrailService;
    }

    /**
     * Post a journal entry (change status from draft to posted).
     *
     * @throws \Exception
     */
    public function post(JournalEntry $journalEntry): JournalEntry
    {
        $beforeSnapshot = $this->auditTrailService->snapshot($journalEntry->fresh());

        $this->periodLockService->assertUnlocked(
            (int) $journalEntry->cooperative_id,
            $journalEntry->journal_date,
            'Posting jurnal'
        );

        if ($journalEntry->isGeneratedCarryForward()) {
            throw new \Exception('Jurnal saldo awal otomatis ini tidak boleh diposting karena saldo tahun lalu akan terhitung dua kali. Hapus jurnalnya.');
        }

        $this->assertNoOtherPostedOpeningBalance($journalEntry);

        // Validate that journal can be posted
        if (! $journalEntry->canBePosted()) {
            $reasons = [];

            if ($journalEntry->status !== 'draft') {
                $reasons[] = "Jurnal sudah berstatus '{$journalEntry->status}'";
            }

            if (! $journalEntry->isBalanced()) {
                $reasons[] = 'Jurnal tidak seimbang (Debit: '.number_format($journalEntry->total_debit, 0, ',', '.').
                  ' vs Kredit: '.number_format($journalEntry->total_credit, 0, ',', '.').')';
            }

            if ($journalEntry->details()->count() < 2) {
                $reasons[] = 'Jurnal harus memiliki minimal 2 detail (debit dan kredit)';
            }

            throw new \Exception('Jurnal tidak dapat di-posting: '.implode(', ', $reasons));
        }

        return DB::transaction(function () use ($journalEntry, $beforeSnapshot) {
            // Update journal entry status
            $journalEntry->update([
                'status' => 'posted',
                'posted_by' => Auth::id(),
                'posted_at' => now(),
            ]);

            // Reload to get fresh data
            $postedJournal = $journalEntry->fresh();
            $this->auditTrailService->log(
                event: 'posted',
                journalEntry: $postedJournal,
                before: $beforeSnapshot,
                after: $this->auditTrailService->snapshot($postedJournal),
                meta: [
                    'source' => 'journal_entry_service',
                ],
            );

            return $postedJournal;
        });
    }

    /**
     * Saldo awal kedua pada tanggal yang sama membuat neraca dobel. Jurnal yang sudah dibalik tidak dihitung.
     *
     * @throws \Exception
     */
    private function assertNoOtherPostedOpeningBalance(JournalEntry $journalEntry): void
    {
        if ($journalEntry->journal_type !== 'opening_balance') {
            return;
        }

        $existing = JournalEntry::query()
            ->where('cooperative_id', $journalEntry->cooperative_id)
            ->where('journal_type', 'opening_balance')
            ->where('status', 'posted')
            ->whereDate('journal_date', $journalEntry->journal_date)
            ->whereNull('reversal_of_id')
            ->whereNull('reversed_at')
            ->whereKeyNot($journalEntry->getKey())
            ->value('journal_number');

        if ($existing) {
            throw new \Exception("Sudah ada jurnal saldo awal yang diposting pada tanggal ini ({$existing}). Balik (reverse) jurnal itu dulu, atau hapus draf ini.");
        }
    }

    /**
     * Post multiple journal entries.
     *
     * @param  Collection  $journalEntries
     * @return array ['success' => int, 'failed' => array]
     */
    public function postMultiple($journalEntries): array
    {
        $success = 0;
        $failed = [];

        foreach ($journalEntries as $journalEntry) {
            try {
                $this->post($journalEntry);
                $success++;
            } catch (\Exception $e) {
                $failed[] = [
                    'journal_number' => $journalEntry->journal_number,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'success' => $success,
            'failed' => $failed,
        ];
    }

    /**
     * Reverse a posted journal entry.
     *
     * @throws \Exception
     */
    public function reverse(JournalEntry $journalEntry, ?string $reason = null): JournalEntry
    {
        $beforeSnapshot = $this->auditTrailService->snapshot($journalEntry->fresh());

        if ($journalEntry->status === 'draft') {
            throw new \Exception('Jurnal draft belum masuk laporan sehingga tidak perlu dibalik. Hapus saja jurnal ini.');
        }

        if (! $journalEntry->canBeReversed()) {
            throw new \Exception('Jurnal tidak dapat di-reverse. Pastikan jurnal sudah di-posting dan belum di-reverse sebelumnya.');
        }

        // Periode jurnal asli yang sudah dikunci tidak boleh disentuh, jadi pembaliknya dibukukan pada hari ini.
        $reverseDate = $this->periodLockService->reversalDate((int) $journalEntry->cooperative_id, $journalEntry->journal_date, 'Reverse jurnal');

        return DB::transaction(function () use ($journalEntry, $reason, $beforeSnapshot, $reverseDate) {
            // Create reverse journal entry
            $reverseJournal = new JournalEntry;
            $reverseJournal->cooperative_id = $journalEntry->cooperative_id;
            $reverseJournal->journal_number = ''; // Will be auto-generated
            $reverseJournal->journal_date = $reverseDate;
            $reverseJournal->description = 'Pembalik: '.$journalEntry->description;
            $reverseJournal->journal_type = $journalEntry->journal_type;
            $reverseJournal->status = 'draft';
            $reverseJournal->reversed_by = null;
            $reverseJournal->reversed_at = null;
            $reverseJournal->notes = $reason ? "Alasan reverse: {$reason}" : "Jurnal pembalik untuk {$journalEntry->journal_number}";
            $reverseJournal->reference_type = 'journal_entry';
            $reverseJournal->reference_id = $journalEntry->id;
            $reverseJournal->reversal_of_id = $journalEntry->id;
            $reverseJournal->save(); // journal_number will be auto-generated in boot()

            // Copy details with reversed debit/credit
            foreach ($journalEntry->details as $detail) {
                $reverseDetail = $detail->replicate();
                $reverseDetail->journal_entry_id = $reverseJournal->id;
                // Swap debit and credit
                $reverseDetail->debit_amount = $detail->credit_amount;
                $reverseDetail->credit_amount = $detail->debit_amount;
                $reverseDetail->save();
            }

            // Jurnal asli tetap terhitung di laporan, jadi pembaliknya ikut diposting agar netonya nol.
            // Diposting setelah baris lengkap karena jurnal yang sudah diposting terkunci.
            $reverseJournal->update(['status' => 'posted', 'posted_by' => Auth::id(), 'posted_at' => now()]);

            // Jurnal asli tetap berstatus posted; penanda dibalik cukup reversed_at/reversed_by.
            // Tanpa event model: periode jurnal asli boleh sudah dikunci, dan pembalik sudah mencatat perubahannya.
            $journalEntry->forceFill(['reversed_by' => Auth::id(), 'reversed_at' => now()])->saveQuietly();

            $this->auditTrailService->log(
                event: 'reversed',
                journalEntry: $journalEntry->fresh(),
                before: $beforeSnapshot,
                after: $this->auditTrailService->snapshot($journalEntry->fresh()),
                meta: [
                    'source' => 'journal_entry_service',
                    'reason' => $reason,
                    'reverse_journal_id' => $reverseJournal->id,
                    'reverse_journal_number' => $reverseJournal->journal_number,
                ],
            );

            $this->auditTrailService->log(
                event: 'created_reverse',
                journalEntry: $reverseJournal->fresh(),
                before: null,
                after: $this->auditTrailService->snapshot($reverseJournal->fresh()),
                meta: [
                    'source' => 'journal_entry_service',
                    'original_journal_id' => $journalEntry->id,
                    'original_journal_number' => $journalEntry->journal_number,
                    'reason' => $reason,
                ],
            );

            return $reverseJournal;
        });
    }

    /**
     * Laporan hanya menghitung jurnal posted, jadi jurnal draft di periode ini membuat SHU salah hitung.
     *
     * @throws \Exception bila masih ada jurnal draft
     */
    public function assertNoDraftJournals(int $cooperativeId, $startDate, $endDate, string $actionLabel): void
    {
        $drafts = JournalEntry::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('status', 'draft')
            ->whereBetween('journal_date', [Carbon::parse($startDate)->toDateString(), Carbon::parse($endDate)->toDateString()])
            ->count();

        if ($drafts > 0) {
            throw new \Exception("{$actionLabel} ditunda: masih ada {$drafts} jurnal draft pada periode ini. Posting atau hapus jurnal tersebut terlebih dahulu agar angkanya lengkap.");
        }
    }

    /**
     * Generate closing entries for a period.
     * Creates 4 journal entries (sesuai standar akuntansi):
     * 1. Close Revenue accounts to Ikhtisar Hasil Usaha (3108)
     * 2. Close COGS accounts to Ikhtisar Hasil Usaha (3108)
     * 3. Close Expense accounts to Ikhtisar Hasil Usaha (3108) — termasuk Beban Pajak (5210)
     *    agar SHU setelah posting penutup = laba bersih setelah pajak (sesuai buku besar).
     * 4. Close Ikhtisar Hasil Usaha (3108) to SHU (3106)
     *
     * @return array ['journals' => array, 'shu_amount' => float]
     *
     * @throws \Exception
     */
    public function generateClosingEntries(int $cooperativeId, string $startDate, string $endDate): array
    {
        $this->assertNoDraftJournals($cooperativeId, $startDate, $endDate, 'Penutupan buku');

        return DB::transaction(function () use ($cooperativeId, $startDate, $endDate) {
            // Get Ikhtisar Hasil Usaha account (3108) - akun perantara untuk jurnal penutup
            $ikhtisarAccount = AutoJournalService::accountFor(AccountCodes::IKHTISAR_HASIL_USAHA, $cooperativeId);

            if (! $ikhtisarAccount || ! $ikhtisarAccount->is_active) {
                throw new \Exception('Akun Ikhtisar Hasil Usaha (3108) tidak ditemukan. Pastikan akun Ikhtisar Hasil Usaha sudah dibuat.');
            }

            // Akun SHU (3106): akun milik koperasi didahulukan, lalu akun global.
            $shuAccount = AutoJournalService::accountFor(AccountCodes::SHU, $cooperativeId);

            if (! $shuAccount || ! $shuAccount->is_active) {
                throw new \Exception('Akun SHU (3106 - Sisa Hasil Usaha) tidak ditemukan. Pastikan akun SHU sudah dibuat.');
            }

            // Get all income statement accounts with their balances
            // Filter berdasarkan category atau account_type untuk memastikan semua akun income statement terambil
            $accounts = ChartOfAccount::query()
                ->forCooperative($cooperativeId)
                ->select([
                    'chart_of_accounts.id',
                    'chart_of_accounts.code',
                    'chart_of_accounts.name',
                    'chart_of_accounts.category',
                    'chart_of_accounts.account_type',
                    DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as debit'),
                    DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as credit'),
                ])
                ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
                ->leftJoin('journal_entries', function ($join) use ($cooperativeId) {
                    $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                        ->where('journal_entries.status', '=', 'posted')
                        ->where('journal_entries.cooperative_id', '=', $cooperativeId);
                })
                ->where('chart_of_accounts.is_active', true)
                ->where(function ($query) {
                    $query->whereIn('chart_of_accounts.category', [
                        'Pendapatan Operasional',
                        'Pendapatan Non Operasional',
                        'Harga Pokok Penjualan',
                        'Beban Operasional',
                        'Beban Non Operasional',
                        'Beban Perkoperasian',
                        'Beban Lain-lain',
                        // Fallback untuk kategori lama (jika ada)
                        'Pendapatan',
                        'HPP',
                        'Beban',
                    ])
                        ->orWhereIn('chart_of_accounts.account_type', ['revenue', 'expense', 'cogs']);
                })
                ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.category', 'chart_of_accounts.account_type')
                ->orderByRaw("FIELD(chart_of_accounts.category, 'Pendapatan Operasional', 'Pendapatan Non Operasional', 'Harga Pokok Penjualan', 'Beban Operasional', 'Beban Non Operasional', 'Beban Perkoperasian', 'Beban Lain-lain', 'Pendapatan', 'HPP', 'Beban')")
                ->orderBy('chart_of_accounts.code')
                ->setBindings([$startDate, $endDate, $startDate, $endDate], 'select')
                ->get();

            // Group accounts by type (revenue, COGS, expense)
            // Gunakan account_type sebagai primary, category sebagai fallback
            $revenueAccounts = $accounts->filter(function ($account) {
                return $account->account_type === 'revenue' || in_array($account->category, [
                    'Pendapatan Operasional',
                    'Pendapatan Non Operasional',
                    'Pendapatan', // Fallback
                ]);
            });

            $cogsAccounts = $accounts->filter(function ($account) {
                return $account->account_type === 'cogs' || in_array($account->category, [
                    'Harga Pokok Penjualan',
                    'HPP', // Fallback
                ]);
            });

            $expenseAccounts = $accounts->filter(function ($account) {
                return $account->account_type === 'expense' || in_array($account->category, [
                    'Beban Operasional',
                    'Beban Non Operasional',
                    'Beban Perkoperasian',
                    'Beban Lain-lain',
                    'Beban', // Fallback
                ]);
            })->reject(function ($account) use ($cogsAccounts, $revenueAccounts) {
                // Pastikan akun tidak ter-closing ganda:
                // akun HPP hanya masuk jurnal HPP, akun pendapatan hanya masuk jurnal pendapatan.
                return $cogsAccounts->contains(fn ($cogs) => $cogs->id === $account->id)
                  || $revenueAccounts->contains(fn ($revenue) => $revenue->id === $account->id);
            });

            $journals = [];
            $totalRevenue = 0;
            $totalCogs = 0;
            $totalExpense = 0;

            // Journal 1: Close Revenue to Ikhtisar Hasil Usaha (3108)
            if ($revenueAccounts->count() > 0) {
                $journal1 = new JournalEntry;
                $journal1->cooperative_id = $cooperativeId;
                $journal1->journal_date = $endDate;
                $journal1->description = 'Penutupan Akun Pendapatan ke Ikhtisar Hasil Usaha';
                $journal1->journal_type = 'closing';
                $journal1->status = 'draft';
                $journal1->save();

                foreach ($revenueAccounts as $account) {
                    $balance = $account->credit - $account->debit;
                    if ($balance > 0) {
                        // Debit Revenue account
                        $detail = new JournalEntryDetail;
                        $detail->journal_entry_id = $journal1->id;
                        $detail->chart_of_account_id = $account->id;
                        $detail->debit_amount = $balance;
                        $detail->credit_amount = 0;
                        $detail->save();

                        $totalRevenue += $balance;
                    }
                }

                // Credit Ikhtisar Hasil Usaha (3108)
                if ($totalRevenue > 0) {
                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal1->id;
                    $detail->chart_of_account_id = $ikhtisarAccount->id;
                    $detail->debit_amount = 0;
                    $detail->credit_amount = $totalRevenue;
                    $detail->save();

                    $journals[] = $journal1->fresh();
                } else {
                    $journal1->delete();
                }
            }

            // Journal 2: Close COGS to Ikhtisar Hasil Usaha (3108)
            if ($cogsAccounts->count() > 0) {
                $journal2 = new JournalEntry;
                $journal2->cooperative_id = $cooperativeId;
                $journal2->journal_date = $endDate;
                $journal2->description = 'Penutupan Akun HPP ke Ikhtisar Hasil Usaha';
                $journal2->journal_type = 'closing';
                $journal2->status = 'draft';
                $journal2->save();

                // Calculate total COGS first
                foreach ($cogsAccounts as $account) {
                    $balance = $account->debit - $account->credit;
                    if ($balance > 0) {
                        $totalCogs += $balance;
                    }
                }

                if ($totalCogs > 0) {
                    // Debit Ikhtisar Hasil Usaha (3108)
                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal2->id;
                    $detail->chart_of_account_id = $ikhtisarAccount->id;
                    $detail->debit_amount = $totalCogs;
                    $detail->credit_amount = 0;
                    $detail->save();

                    // Credit COGS accounts
                    foreach ($cogsAccounts as $account) {
                        $balance = $account->debit - $account->credit;
                        if ($balance > 0) {
                            $detail = new JournalEntryDetail;
                            $detail->journal_entry_id = $journal2->id;
                            $detail->chart_of_account_id = $account->id;
                            $detail->debit_amount = 0;
                            $detail->credit_amount = $balance;
                            $detail->save();
                        }
                    }

                    $journals[] = $journal2->fresh();
                } else {
                    $journal2->delete();
                }
            }

            // Journal 3: Close Expenses to Ikhtisar Hasil Usaha (3108)
            if ($expenseAccounts->count() > 0) {
                $journal3 = new JournalEntry;
                $journal3->cooperative_id = $cooperativeId;
                $journal3->journal_date = $endDate;
                $journal3->description = 'Penutupan Akun Beban ke Ikhtisar Hasil Usaha';
                $journal3->journal_type = 'closing';
                $journal3->status = 'draft';
                $journal3->save();

                // Calculate total Expense first
                foreach ($expenseAccounts as $account) {
                    $balance = $account->debit - $account->credit;
                    if ($balance > 0) {
                        $totalExpense += $balance;
                    }
                }

                if ($totalExpense > 0) {
                    // Debit Ikhtisar Hasil Usaha (3108)
                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal3->id;
                    $detail->chart_of_account_id = $ikhtisarAccount->id;
                    $detail->debit_amount = $totalExpense;
                    $detail->credit_amount = 0;
                    $detail->save();

                    // Credit Expense accounts
                    foreach ($expenseAccounts as $account) {
                        $balance = $account->debit - $account->credit;
                        if ($balance > 0) {
                            $detail = new JournalEntryDetail;
                            $detail->journal_entry_id = $journal3->id;
                            $detail->chart_of_account_id = $account->id;
                            $detail->debit_amount = 0;
                            $detail->credit_amount = $balance;
                            $detail->save();
                        }
                    }

                    $journals[] = $journal3->fresh();
                } else {
                    $journal3->delete();
                }
            }

            // Journal 4: Close Ikhtisar Hasil Usaha (3108) to SHU (3106)
            // Calculate net income/loss from Ikhtisar Hasil Usaha
            $shuAmount = $totalRevenue - $totalCogs - $totalExpense;

            if (abs($shuAmount) > 0.01) { // Only create journal if there's a significant amount
                $journal4 = new JournalEntry;
                $journal4->cooperative_id = $cooperativeId;
                $journal4->journal_date = $endDate;
                $journal4->description = $shuAmount > 0
                  ? 'Penutupan Ikhtisar Hasil Usaha (Laba) ke SHU'
                  : 'Penutupan Ikhtisar Hasil Usaha (Rugi) ke SHU';
                $journal4->journal_type = 'closing';
                $journal4->status = 'draft';
                $journal4->save();

                if ($shuAmount > 0) {
                    // Laba: Debit Ikhtisar Hasil Usaha, Credit SHU
                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal4->id;
                    $detail->chart_of_account_id = $ikhtisarAccount->id;
                    $detail->debit_amount = abs($shuAmount);
                    $detail->credit_amount = 0;
                    $detail->save();

                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal4->id;
                    $detail->chart_of_account_id = $shuAccount->id;
                    $detail->debit_amount = 0;
                    $detail->credit_amount = abs($shuAmount);
                    $detail->save();
                } else {
                    // Rugi: Debit SHU, Credit Ikhtisar Hasil Usaha
                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal4->id;
                    $detail->chart_of_account_id = $shuAccount->id;
                    $detail->debit_amount = abs($shuAmount);
                    $detail->credit_amount = 0;
                    $detail->save();

                    $detail = new JournalEntryDetail;
                    $detail->journal_entry_id = $journal4->id;
                    $detail->chart_of_account_id = $ikhtisarAccount->id;
                    $detail->debit_amount = 0;
                    $detail->credit_amount = abs($shuAmount);
                    $detail->save();
                }

                $journals[] = $journal4->fresh();
            }

            return [
                'journals' => $journals,
                'shu_amount' => $shuAmount,
                'total_revenue' => $totalRevenue,
                'total_cogs' => $totalCogs,
                'total_expense' => $totalExpense,
            ];
        });
    }
}
