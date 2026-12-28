<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\ConsignmentEntry;
use App\Models\CourierWithdrawal;
use App\Models\DeliverySetting;
use App\Models\FixedAsset;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\JournalFailure;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\ProgramTransaction;
use App\Models\SavingBalancePayment;
use App\Models\SavingTransaction;
use App\Services\Consignment\ConsignmentJournalService;
use App\Support\AccountCodes;
use App\Support\ConcurrentUpdate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AutoJournalService
{
    /** Alasan kegagalan terakhir, dibaca pembungkus untuk dicatat ke daftar jurnal gagal. */
    private static ?string $lastError = null;

    /**
     * Akun bagan akun untuk satu koperasi: akun milik koperasi itu didahulukan, lalu akun bawaan (global).
     * Akun koperasi lain tidak pernah dipakai, walau kodenya sama.
     */
    public static function accountFor(string $code, ?int $cooperativeId): ?ChartOfAccount
    {
        return ChartOfAccount::query()
            ->where('code', $code)
            ->when(
                $cooperativeId,
                fn ($query) => $query->forCooperative((int) $cooperativeId),
                fn ($query) => $query->whereNull('cooperative_id'),
            )
            ->orderByRaw('cooperative_id is null')
            ->first();
    }

    /**
     * Jurnal yang total debit dan kreditnya beda tidak boleh tersimpan. Dilempar di dalam transaksi database,
     * jadi jurnalnya dibatalkan dan masuk daftar jurnal gagal untuk dicoba ulang.
     */
    public static function assertBalanced(JournalEntry $journalEntry): void
    {
        $totals = JournalEntryDetail::query()
            ->where('journal_entry_id', $journalEntry->id)
            ->selectRaw('COALESCE(SUM(debit_amount), 0) as debit, COALESCE(SUM(credit_amount), 0) as credit')
            ->first();

        if (abs((float) $totals->debit - (float) $totals->credit) >= 0.01) {
            throw new \RuntimeException(sprintf(
                'Jurnal %s tidak seimbang: debit %s, kredit %s.',
                $journalEntry->description,
                number_format((float) $totals->debit, 2, ',', '.'),
                number_format((float) $totals->credit, 2, ',', '.'),
            ));
        }
    }

    /**
     * Create journal entry from saving transaction
     */
    public static function createFromSavingTransaction(SavingTransaction $transaction): ?JournalEntry
    {
        try {
            // Potong simpanan untuk pelunasan kredit anggota dijurnal oleh MemberCreditJournalService
            // (Debit Simpanan Sukarela, Kredit Piutang), bukan sebagai penarikan tunai/bank.
            if (str_contains((string) $transaction->description, MemberCreditJournalService::SAVING_OFFSET_MARKER)) {
                return null;
            }

            // Pembayaran belanja dengan saldo simpanan (dan pengembaliannya) tidak menggerakkan kas; jurnalnya ikut
            // jurnal penjualan pesanan atau POS.
            if (str_contains((string) $transaction->description, SavingBalancePaymentService::PAYMENT_MARKER)) {
                return null;
            }

            // Pencairan SHU ke simpanan dijurnal oleh ShuPayoutService (Debit 2114, Kredit 2101), tanpa kas/bank.
            if (str_contains((string) $transaction->description, ShuPayoutService::PAYOUT_MARKER)) {
                return null;
            }

            // Pembayaran penitip ke simpanan dijurnal oleh ConsignmentJournalService (Debit 2107, Kredit 2101).
            if (str_contains((string) $transaction->description, ConsignmentJournalService::PAYOUT_MARKER)) {
                return null;
            }

            Log::info("AutoJournalService: Starting journal creation for transaction #{$transaction->id}");

            // Check if journal already exists for this transaction
            $existingJournal = JournalEntry::where('reference_type', SavingTransaction::class)
                ->where('reference_id', $transaction->id)
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for saving transaction #{$transaction->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load relationships
            $transaction->load(['paymentMethod', 'savingAccount.savingType']);
            Log::info("AutoJournalService: Loaded relationships for transaction #{$transaction->id}");

            $transactionType = strtolower((string) $transaction->transaction_type);

            // Check if this is from SavingWithdrawal by checking description
            // If description contains [DISBURSEMENT_METHOD:xxx], use that instead of payment method type
            $disbursementMethod = null;
            if (preg_match('/\[DISBURSEMENT_METHOD:(\w+)\]/', $transaction->description ?? '', $matches)) {
                $disbursementMethod = strtolower($matches[1]);
                Log::info("AutoJournalService: Found disbursement_method from description: {$disbursementMethod}");
            }

            // For withdrawal from SavingWithdrawal, use disbursement_method directly
            // For other transactions, use payment method type
            if ($transactionType === 'penarikan' && $disbursementMethod) {
                // Map disbursement_method directly to account code
                $creditAccountCode = match ($disbursementMethod) {
                    'transfer' => '1102', // Bank
                    'cash' => '1101', // Kas
                    default => '1101', // Default ke Kas
                };
                $paymentMethodType = $disbursementMethod; // For logging
            } else {
                // Use payment method type from payment method
                $paymentMethodType = $transaction->paymentMethod?->type ?? 'cash';
                // Map payment method type to account code
                $creditAccountCode = self::getDebitAccountCode($paymentMethodType);
            }

            Log::info("AutoJournalService: Transaction type: {$transactionType}, Payment method: {$paymentMethodType}");

            // Handle withdrawal differently from deposit
            if ($transactionType === 'penarikan') {
                // For withdrawal: Debit Simpanan (based on saving type), Credit Kas/Bank
                // Determine account code based on saving type (pokok/wajib/sukarela)
                $savingTypeName = strtolower($transaction->savingAccount?->savingType?->name ?? '');
                $debitAccountCode = self::getAccountCodeForSavingType($savingTypeName);
                // $creditAccountCode already set above (Kas/Bank from payment method)
            } else {
                // For deposit: Debit Kas/Bank, Credit Simpanan
                $debitAccountCode = $creditAccountCode; // Kas/Bank (from payment method)
                $creditAccountCode = self::getCreditAccountCodeForSaving($transactionType); // Simpanan
            }

            Log::info("AutoJournalService: Account codes - Debit: {$debitAccountCode}, Credit: {$creditAccountCode}");

            $debitAccount = self::accountFor($debitAccountCode, $transaction->cooperative_id);
            $creditAccount = self::accountFor($creditAccountCode, $transaction->cooperative_id);

            if (! $debitAccount) {
                Log::error("AutoJournalService: Debit account not found for saving transaction #{$transaction->id}. Account code: {$debitAccountCode}, Transaction type: {$transactionType}, Payment method: {$paymentMethodType}");

                return null;
            }

            if (! $creditAccount) {
                Log::error("AutoJournalService: Credit account not found for saving transaction #{$transaction->id}. Account code: {$creditAccountCode}, Transaction type: {$transactionType}");

                return null;
            }

            Log::info("AutoJournalService: Found accounts for transaction #{$transaction->id}. Debit: {$debitAccount->code} ({$debitAccount->name}), Credit: {$creditAccount->code} ({$creditAccount->name})");

            // Create journal entry
            return DB::transaction(function () use ($transaction, $debitAccount, $creditAccount, $transactionType) {
                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $transaction->cooperative_id,
                    'journal_date' => $transaction->transaction_date ?? now()->toDateString(),
                    'description' => self::getJournalDescription($transaction, $transactionType),
                    'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
                    'reference_type' => SavingTransaction::class,
                    'reference_id' => $transaction->id,
                    'status' => 'draft', // Default draft, perlu approval
                    'notes' => "Jurnal otomatis dari transaksi simpanan #{$transaction->reference_number}",
                ]);

                $description = $transactionType === 'penarikan' ? 'Penarikan' : "Setoran {$transactionType}";

                // Create journal details
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $debitAccount->id,
                    'debit_amount' => $transaction->amount,
                    'credit_amount' => 0,
                    'description' => $description,
                    'order' => 0,
                ]);

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $creditAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $transaction->amount,
                    'description' => $description,
                    'order' => 1,
                ]);

                Log::info("Auto journal created for saving transaction #{$transaction->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for saving transaction #{$transaction->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Buat jurnal pembalik (draft) dari jurnal asli: debit dan kredit ditukar, ditautkan lewat reversal_of_id,
     * dan jurnal asli ditandai sudah dibalik agar tidak bisa dibalik lagi secara manual.
     *
     * @param  array<string, mixed>  $attributes
     */
    private static function createReversalOf(JournalEntry $original, array $attributes): JournalEntry
    {
        $attributes['journal_date'] = app(AccountingPeriodLockService::class)->reversalDate(
            (int) $original->cooperative_id,
            $attributes['journal_date'] ?? $original->journal_date,
            'Pembalikan jurnal'
        )->toDateString();

        $reversal = JournalEntry::create([
            ...$attributes,
            'reversal_of_id' => $original->id,
        ]);

        foreach ($original->details as $index => $detail) {
            JournalEntryDetail::create([
                'journal_entry_id' => $reversal->id,
                'chart_of_account_id' => $detail->chart_of_account_id,
                'debit_amount' => $detail->credit_amount,
                'credit_amount' => $detail->debit_amount,
                'description' => 'Pembalikan: '.($detail->description ?? ''),
                'order' => $index,
            ]);
        }

        $original->forceFill(['reversed_at' => now(), 'reversed_by' => Auth::id()])->saveQuietly();

        return $reversal;
    }

    /**
     * Create reversal journal entry for saving transaction
     */
    public static function reverseFromSavingTransaction(SavingTransaction $transaction): ?JournalEntry
    {
        try {
            // Find original journal entry
            $originalJournal = JournalEntry::where('reference_type', SavingTransaction::class)
                ->where('reference_id', $transaction->id)
                ->whereNull('reversal_of_id')
                ->first();

            if (! $originalJournal) {
                Log::info("No journal entry found to reverse for saving transaction #{$transaction->id}");

                return null;
            }

            // Cek apakah jurnal asli ini sudah pernah dibalik
            $existingReversal = JournalEntry::where('reversal_of_id', $originalJournal->id)
                ->first();

            if ($existingReversal) {
                Log::info("Reversal journal already exists for saving transaction #{$transaction->id}");

                return $existingReversal;
            }

            // Create reversal journal entry
            return DB::transaction(function () use ($transaction, $originalJournal) {
                $reversalJournal = self::createReversalOf($originalJournal, [
                    'cooperative_id' => $transaction->cooperative_id,
                    'journal_date' => $originalJournal->journal_date,
                    'description' => 'Pembalikan: '.$originalJournal->description,
                    'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
                    'reference_type' => SavingTransaction::class,
                    'reference_id' => $transaction->id,
                    'status' => 'draft',
                    'notes' => "Pembalikan jurnal otomatis dari transaksi simpanan #{$transaction->reference_number}",
                ]);

                Log::info("Reversal journal created for saving transaction #{$transaction->id}: {$reversalJournal->journal_number}");

                return $reversalJournal;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create reversal journal for saving transaction #{$transaction->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Get debit account code based on payment method type
     */
    private static function getDebitAccountCode(string $paymentMethodType): string
    {
        // Mapping payment method ke account code
        // Payment method types: cash, bank_transfer, qris, ewallet, other
        return match (strtolower($paymentMethodType)) {
            'bank_transfer', 'qris', 'ewallet' => '1102', // Bank (untuk semua non-cash)
            'cash' => '1101', // Kas
            default => '1101', // Default ke Kas untuk safety
        };
    }

    /**
     * Akun simpanan yang didebit saat belanja dibayar dengan saldo simpanan, menurut jenis simpanan rekening yang dipotong.
     */
    private static function savingBalanceDebitCode(Model $payable): string
    {
        $payment = SavingBalancePayment::query()
            ->with('savingAccount.savingType')
            ->where('payable_type', $payable->getMorphClass())
            ->where('payable_id', $payable->getKey())
            ->first();

        return self::getAccountCodeForSavingType(mb_strtolower((string) $payment?->savingAccount?->savingType?->name));
    }

    /**
     * Get credit account code for saving transaction
     */
    private static function getCreditAccountCodeForSaving(string $transactionType): string
    {
        return match ($transactionType) {
            'pokok' => '3101', // Simpanan Pokok
            'wajib' => '3102', // Simpanan Wajib
            'sukarela' => '2101', // Simpanan Sukarela Anggota
            'penarikan' => '2101', // Penarikan dari Simpanan Sukarela (fallback, should use getAccountCodeForSavingType instead)
            default => '2101', // Default to Simpanan Sukarela Anggota
        };
    }

    /**
     * Get account code based on saving type name
     * Used for withdrawal transactions to determine correct account
     */
    public static function getAccountCodeForSavingType(string $savingTypeName): string
    {
        // Check if name contains keywords
        if (strpos($savingTypeName, 'pokok') !== false) {
            return '3101'; // Simpanan Pokok
        } elseif (strpos($savingTypeName, 'wajib') !== false) {
            return '3102'; // Simpanan Wajib
        } elseif (strpos($savingTypeName, 'sukarela') !== false) {
            return '2101'; // Simpanan Sukarela Anggota
        } else {
            // Default to Simpanan Sukarela for safety
            Log::warning("AutoJournalService: Unknown saving type name '{$savingTypeName}', defaulting to Simpanan Sukarela (2101)");

            return '2101';
        }
    }

    /**
     * Get journal description
     */
    private static function getJournalDescription(SavingTransaction $transaction, string $transactionType): string
    {
        $typeLabel = match ($transactionType) {
            'pokok' => 'Simpanan Pokok',
            'wajib' => 'Simpanan Wajib',
            'sukarela' => 'Simpanan Sukarela',
            'penarikan' => 'Penarikan Simpanan',
            default => 'Transaksi Simpanan',
        };

        $memberName = $transaction->savingAccount?->member?->full_name ?? 'Anggota';
        $amount = number_format($transaction->amount, 0, ',', '.');

        return "{$typeLabel} - {$memberName} - Rp {$amount}";
    }

    /**
     * Create journal entry from loan (disbursement)
     */
    public static function createFromLoan(Loan $loan): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for loan #{$loan->id}");

            // Check if journal already exists for this loan
            $existingJournal = JournalEntry::where('reference_type', Loan::class)
                ->where('reference_id', $loan->id)
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for loan #{$loan->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load relationships
            $loan->load(['member', 'loanType']);
            Log::info("AutoJournalService: Loaded relationships for loan #{$loan->id}");

            // Account codes for loan disbursement
            // Debit: Pinjaman Anggota (1109) - pinjaman yang diberikan kepada anggota (full amount)
            // Credit: Kas/Bank (1101/1102) - uang yang dicairkan (amount - total biaya)
            // Credit: Pendapatan Provisi dan Administrasi (4113) - total biaya (admin/provisi/lain-lain)

            $adminFee = (float) ($loan->admin_fee ?? 0);
            $provisionFee = (float) ($loan->provision_fee ?? 0);
            $otherFee = (float) ($loan->other_fee ?? 0);
            $totalFee = $adminFee + $provisionFee + $otherFee;
            $disbursedAmount = $loan->amount - $totalFee;

            // Get disbursement_method from loan model (default to cash if not specified)
            $disbursementMethod = strtolower($loan->disbursement_method ?? 'cash');
            Log::info("AutoJournalService: Disbursement method for loan #{$loan->id}: {$disbursementMethod}");

            // Map disbursement_method to account code
            $cashAccountCode = match ($disbursementMethod) {
                'transfer' => '1102', // Bank
                'cash' => '1101', // Kas
                default => '1101', // Default ke Kas
            };

            $debitAccountCode = AccountCodes::PINJAMAN_ANGGOTA; // Pinjaman Anggota (lebih tepat untuk pinjaman kepada anggota)
            $revenueAccountCode = AccountCodes::PENDAPATAN_PROVISI_PINJAMAN; // Provisi, administrasi, dan biaya pinjaman lain

            Log::info("AutoJournalService: Account codes - Debit: {$debitAccountCode}, Credit Cash: {$cashAccountCode}, Credit Revenue: {$revenueAccountCode}");
            Log::info("AutoJournalService: Loan amount: {$loan->amount}, Total fee: {$totalFee}, Disbursed amount: {$disbursedAmount}");

            $debitAccount = self::accountFor($debitAccountCode, $loan->cooperative_id);
            $cashAccount = self::accountFor($cashAccountCode, $loan->cooperative_id);
            $revenueAccount = self::accountFor($revenueAccountCode, $loan->cooperative_id)
                ?? self::accountFor(AccountCodes::PENDAPATAN_LAINNYA, $loan->cooperative_id);

            if (! $debitAccount) {
                Log::error("AutoJournalService: Debit account not found for loan #{$loan->id}. Account code: {$debitAccountCode}");

                return null;
            }

            if (! $cashAccount) {
                Log::error("AutoJournalService: Cash account not found for loan #{$loan->id}. Account code: {$cashAccountCode}");

                return null;
            }

            if (! $revenueAccount && $totalFee > 0) {
                Log::error("AutoJournalService: Revenue account not found for loan #{$loan->id}. Account code: {$revenueAccountCode}");

                return null;
            }

            Log::info("AutoJournalService: Found accounts for loan #{$loan->id}. Debit: {$debitAccount->code} ({$debitAccount->name}), Credit Cash: {$cashAccount->code} ({$cashAccount->name}), Credit Revenue: ".($revenueAccount ? "{$revenueAccount->code} ({$revenueAccount->name})" : 'N/A'));

            // Create journal entry
            return DB::transaction(function () use ($loan, $debitAccount, $cashAccount, $revenueAccount, $totalFee, $disbursedAmount) {
                $memberName = $loan->member?->full_name ?? 'Anggota';
                $amount = number_format($loan->amount, 0, ',', '.');

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $loan->cooperative_id,
                    'journal_date' => $loan->disbursement_date ?? now()->toDateString(),
                    'description' => "Pencairan Pinjaman - {$memberName} - Rp {$amount}",
                    'journal_type' => 'auto',
                    'reference_type' => Loan::class,
                    'reference_id' => $loan->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari pencairan pinjaman #{$loan->loan_number}",
                ]);

                // Create journal details
                // 1. Debit: Piutang Usaha Gerai (full amount)
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $debitAccount->id,
                    'debit_amount' => $loan->amount,
                    'credit_amount' => 0,
                    'description' => "Piutang Pinjaman - {$loan->loan_number}",
                    'order' => 0,
                ]);

                // 2. Credit: Kas/Bank (amount - admin_fee)
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $cashAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $disbursedAmount,
                    'description' => "Pencairan Pinjaman - {$loan->loan_number}",
                    'order' => 1,
                ]);

                // 3. Credit: Pendapatan Lainnya (total biaya) - hanya jika ada biaya
                if ($totalFee > 0 && $revenueAccount) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $revenueAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $totalFee,
                        'description' => "Biaya Pinjaman (admin/provisi/lain-lain) - {$loan->loan_number}",
                        'order' => 2,
                    ]);
                }

                Log::info("Auto journal created for loan #{$loan->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for loan #{$loan->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Jurnal penyesuaian PPAP: menyamakan saldo Penyisihan Pinjaman Tak Tertagih (1110)
     * dengan penyisihan yang dibutuhkan. Hanya selisihnya yang dijurnal, berstatus draft.
     * Satu jurnal per koperasi per tanggal; mengembalikan null bila tidak ada selisih atau sudah ada.
     */
    public static function createLoanProvisionAdjustment(int $cooperativeId, float $requiredProvision, ?string $journalDate = null): ?JournalEntry
    {
        try {
            $journalDate ??= now()->toDateString();

            $alreadyExists = JournalEntry::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('reference_type', 'loan_provision')
                ->whereOnDate('journal_date', $journalDate)
                ->exists();

            if ($alreadyExists) {
                return null;
            }

            $provisionAccount = ChartOfAccount::where('code', AccountCodes::PENYISIHAN_PINJAMAN)->first();
            $expenseAccount = ChartOfAccount::where('code', '5214')->first();

            if (! $provisionAccount || ! $expenseAccount) {
                Log::error("AutoJournalService: Akun PPAP (1110/5214) tidak ditemukan untuk koperasi #{$cooperativeId}");

                return null;
            }

            $currentBalance = (float) JournalEntryDetail::query()
                ->where('chart_of_account_id', $provisionAccount->id)
                ->whereHas('journalEntry', fn ($query) => $query
                    ->where('cooperative_id', $cooperativeId)
                    ->where('status', '!=', 'reversed')
                    ->whereDateUntil('journal_date', $journalDate))
                ->selectRaw('COALESCE(SUM(credit_amount - debit_amount), 0) as balance')
                ->value('balance');

            $difference = round($requiredProvision - $currentBalance, 2);

            if (abs($difference) < 1) {
                return null;
            }

            $amount = abs($difference);
            $isIncrease = $difference > 0;
            $formatted = number_format($amount, 0, ',', '.');

            return DB::transaction(function () use ($cooperativeId, $journalDate, $provisionAccount, $expenseAccount, $amount, $isIncrease, $requiredProvision, $currentBalance, $formatted): JournalEntry {
                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $cooperativeId,
                    'journal_date' => $journalDate,
                    'description' => ($isIncrease ? 'Penambahan' : 'Pengurangan')." Penyisihan Pinjaman Tak Tertagih (PPAP) - Rp {$formatted}",
                    'journal_type' => 'adjusting',
                    'reference_type' => 'loan_provision',
                    'reference_id' => $cooperativeId,
                    'status' => 'draft',
                    'notes' => 'Jurnal otomatis PPAP. Kebutuhan penyisihan Rp '.number_format($requiredProvision, 0, ',', '.').', saldo 1110 sebelumnya Rp '.number_format($currentBalance, 0, ',', '.').'.',
                ]);

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $isIncrease ? $expenseAccount->id : $provisionAccount->id,
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'description' => $isIncrease ? 'Beban Penyisihan Pinjaman Tak Tertagih' : 'Pengurangan Penyisihan Pinjaman Tak Tertagih',
                    'order' => 0,
                ]);

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $isIncrease ? $provisionAccount->id : $expenseAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'description' => $isIncrease ? 'Penyisihan Pinjaman Tak Tertagih' : 'Pemulihan Beban Penyisihan',
                    'order' => 1,
                ]);

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create PPAP adjustment journal for cooperative #{$cooperativeId}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create reversal journal entry for loan
     */
    public static function reverseFromLoan(Loan $loan): ?JournalEntry
    {
        try {
            // Find original journal entry
            $originalJournal = JournalEntry::where('reference_type', Loan::class)
                ->where('reference_id', $loan->id)
                ->whereNull('reversal_of_id')
                ->first();

            if (! $originalJournal) {
                Log::info("No journal entry found to reverse for loan #{$loan->id}");

                return null;
            }

            // Cek apakah jurnal asli ini sudah pernah dibalik
            $existingReversal = JournalEntry::where('reversal_of_id', $originalJournal->id)
                ->first();

            if ($existingReversal) {
                Log::info("Reversal journal already exists for loan #{$loan->id}");

                return $existingReversal;
            }

            // Create reversal journal entry
            return DB::transaction(function () use ($loan, $originalJournal) {
                $reversalJournal = self::createReversalOf($originalJournal, [
                    'cooperative_id' => $loan->cooperative_id,
                    'journal_date' => $originalJournal->journal_date,
                    'description' => 'Pembalikan: '.$originalJournal->description,
                    'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
                    'reference_type' => Loan::class,
                    'reference_id' => $loan->id,
                    'status' => 'draft',
                    'notes' => "Pembalikan jurnal otomatis dari pinjaman #{$loan->loan_number}",
                ]);

                Log::info("Reversal journal created for loan #{$loan->id}: {$reversalJournal->journal_number}");

                return $reversalJournal;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create reversal journal for loan #{$loan->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create journal entry from loan payment
     */
    public static function createFromLoanPayment(LoanPayment $loanPayment): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for loan payment #{$loanPayment->id}");

            // Check if journal already exists for this payment
            $existingJournal = JournalEntry::where('reference_type', LoanPayment::class)
                ->where('reference_id', $loanPayment->id)
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for loan payment #{$loanPayment->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load relationships
            $loanPayment->load(['loan.member', 'paymentMethod']);
            Log::info("AutoJournalService: Loaded relationships for loan payment #{$loanPayment->id}");

            // Account codes for loan payment
            // Debit: Kas/Bank (1101/1102) - uang yang diterima (berdasarkan payment method)
            // Credit: Pinjaman Anggota (1109) - untuk principal_payment (konsisten dengan jurnal pencairan)
            // Credit: Pendapatan Jasa Pinjaman Anggota (4109) - untuk interest_payment
            // Credit: Pendapatan Denda Pinjaman (4112) - untuk late_fee_payment (jika ada)

            // Get payment method type to determine debit account
            $paymentMethodType = $loanPayment->paymentMethod?->type ?? 'cash';
            $debitAccountCode = self::getDebitAccountCode($paymentMethodType); // Kas atau Bank
            $pinjamanAccountCode = AccountCodes::PINJAMAN_ANGGOTA; // Pinjaman Anggota (konsisten dengan jurnal pencairan)
            $bungaAccountCode = AccountCodes::PENDAPATAN_JASA_PINJAMAN; // Pendapatan Jasa Pinjaman Anggota
            $dendaAccountCode = AccountCodes::PENDAPATAN_DENDA_PINJAMAN;

            Log::info("AutoJournalService: Payment method type: {$paymentMethodType}, Debit account: {$debitAccountCode}");

            $debitAccount = self::accountFor($debitAccountCode, $loanPayment->cooperative_id);
            $pinjamanAccount = self::accountFor($pinjamanAccountCode, $loanPayment->cooperative_id);
            $bungaAccount = self::accountFor($bungaAccountCode, $loanPayment->cooperative_id);
            $dendaAccount = self::accountFor($dendaAccountCode, $loanPayment->cooperative_id)
                ?? self::accountFor(AccountCodes::PENDAPATAN_LAINNYA, $loanPayment->cooperative_id);

            if (! $debitAccount || ! $pinjamanAccount || ! $bungaAccount || ! $dendaAccount) {
                Log::error("AutoJournalService: One or more accounts not found for loan payment #{$loanPayment->id}");

                return null;
            }

            Log::info("AutoJournalService: Found accounts for loan payment #{$loanPayment->id}. Debit: {$debitAccount->code} ({$debitAccount->name}), Pinjaman: {$pinjamanAccount->code} ({$pinjamanAccount->name})");

            // Create journal entry
            return DB::transaction(function () use ($loanPayment, $debitAccount, $pinjamanAccount, $bungaAccount, $dendaAccount) {
                $memberName = $loanPayment->loan?->member?->full_name ?? 'Anggota';
                $amount = number_format($loanPayment->amount, 0, ',', '.');

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $loanPayment->cooperative_id,
                    'journal_date' => $loanPayment->payment_date ?? now()->toDateString(),
                    'description' => "Pembayaran Angsuran Pinjaman - {$memberName} - Rp {$amount}",
                    'journal_type' => 'auto',
                    'reference_type' => LoanPayment::class,
                    'reference_id' => $loanPayment->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari pembayaran angsuran #{$loanPayment->reference_number}",
                ]);

                $order = 0;

                // Debit: Kas
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $debitAccount->id,
                    'debit_amount' => $loanPayment->amount,
                    'credit_amount' => 0,
                    'description' => 'Penerimaan Pembayaran Angsuran',
                    'order' => $order++,
                ]);

                // Credit: Pinjaman Anggota (principal payment)
                if ($loanPayment->principal_payment > 0) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $pinjamanAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $loanPayment->principal_payment,
                        'description' => 'Pengurangan Pinjaman (Pokok)',
                        'order' => $order++,
                    ]);
                }

                // Credit: Pendapatan Jasa USP (interest payment)
                if ($loanPayment->interest_payment > 0) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $bungaAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $loanPayment->interest_payment,
                        'description' => 'Pendapatan Bunga Pinjaman',
                        'order' => $order++,
                    ]);
                }

                // Credit: Pendapatan Lain-lain (late fee payment)
                if ($loanPayment->late_fee_payment > 0) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $dendaAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $loanPayment->late_fee_payment,
                        'description' => 'Pendapatan Denda Keterlambatan',
                        'order' => $order++,
                    ]);
                }

                Log::info("Auto journal created for loan payment #{$loanPayment->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for loan payment #{$loanPayment->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create reversal journal entry for loan payment
     */
    public static function reverseFromLoanPayment(LoanPayment $loanPayment): ?JournalEntry
    {
        try {
            // Find original journal entry
            $originalJournal = JournalEntry::where('reference_type', LoanPayment::class)
                ->where('reference_id', $loanPayment->id)
                ->whereNull('reversal_of_id')
                ->first();

            if (! $originalJournal) {
                Log::info("No journal entry found to reverse for loan payment #{$loanPayment->id}");

                return null;
            }

            // Cek apakah jurnal asli ini sudah pernah dibalik
            $existingReversal = JournalEntry::where('reversal_of_id', $originalJournal->id)
                ->first();

            if ($existingReversal) {
                Log::info("Reversal journal already exists for loan payment #{$loanPayment->id}");

                return $existingReversal;
            }

            // Create reversal journal entry
            return DB::transaction(function () use ($loanPayment, $originalJournal) {
                $reversalJournal = self::createReversalOf($originalJournal, [
                    'cooperative_id' => $loanPayment->cooperative_id,
                    'journal_date' => $originalJournal->journal_date,
                    'description' => 'Pembalikan: '.$originalJournal->description,
                    'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
                    'reference_type' => LoanPayment::class,
                    'reference_id' => $loanPayment->id,
                    'status' => 'draft',
                    'notes' => "Pembalikan jurnal otomatis dari pembayaran angsuran #{$loanPayment->reference_number}",
                ]);

                Log::info("Reversal journal created for loan payment #{$loanPayment->id}: {$reversalJournal->journal_number}");

                return $reversalJournal;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create reversal journal for loan payment #{$loanPayment->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create journal entry from POS transaction
     */
    public static function createFromPosTransaction(PosTransaction $posTransaction): ?JournalEntry
    {
        self::$lastError = null;

        $journal = self::buildPosTransactionJournal($posTransaction);

        JournalFailureService::track($posTransaction, JournalFailure::KIND_POS_SALE, $journal, self::$lastError);

        return $journal;
    }

    private static function buildPosTransactionJournal(PosTransaction $posTransaction): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for POS transaction #{$posTransaction->id}");

            // Check if journal already exists for this transaction (exclude reversal journals)
            $existingJournal = self::activePosJournals($posTransaction)->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for POS transaction #{$posTransaction->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load relationships - refresh to ensure details are loaded
            $posTransaction->refresh();
            $posTransaction->load(['store', 'paymentMethod', 'details.product']);

            Log::info("AutoJournalService: Loaded relationships for POS transaction #{$posTransaction->id}");
            Log::info('AutoJournalService: Details count: '.$posTransaction->details->count());

            // Debug: log each detail
            foreach ($posTransaction->details as $detail) {
                Log::info("AutoJournalService: Detail #{$detail->id} - cost_price: ".($detail->cost_price ?? 'null').', quantity: '.($detail->quantity ?? 'null'));
            }

            // Get account codes based on store type
            $storeType = strtolower((string) ($posTransaction->store?->store_type ?? 'gerai_sembako'));
            $accountCodes = self::getAccountCodesForStoreType($storeType);

            // Determine if customer is member or not
            $isMember = ! empty($posTransaction->member_id);
            $penjualanAccountCode = $isMember
              ? $accountCodes['penjualan_anggota']
              : $accountCodes['penjualan_non_anggota'];

            Log::info('AutoJournalService: Customer is '.($isMember ? 'member' : 'non-member').", Penjualan account: {$penjualanAccountCode}");

            // Get payment method type to determine debit account
            $paymentMethodType = $posTransaction->paymentMethod?->type ?? 'cash';
            // Belanja kredit anggota tidak menerima uang: penjualan dicatat sebagai piutang usaha.
            // Dibayar dengan saldo simpanan: yang berkurang simpanan anggota, bukan kas.
            $debitAccountCode = match ($paymentMethodType) {
                PaymentMethod::TYPE_MEMBER_CREDIT => MemberCreditJournalService::receivableAccountCode($storeType),
                PaymentMethod::TYPE_SAVING_BALANCE => self::savingBalanceDebitCode($posTransaction),
                default => self::getDebitAccountCode($paymentMethodType), // Kas atau Bank
            };

            Log::info("AutoJournalService: Payment method type: {$paymentMethodType}, Debit account: {$debitAccountCode}");

            $debitAccount = self::accountFor($debitAccountCode, $posTransaction->cooperative_id);
            $penjualanAccount = self::accountFor($penjualanAccountCode, $posTransaction->cooperative_id);
            $hppAccount = self::accountFor($accountCodes['hpp'], $posTransaction->cooperative_id);
            $persediaanAccount = self::accountFor($accountCodes['persediaan'], $posTransaction->cooperative_id);

            if (! $debitAccount || ! $penjualanAccount || ! $hppAccount || ! $persediaanAccount) {
                Log::error("AutoJournalService: One or more accounts not found for POS transaction #{$posTransaction->id}. Store type: {$storeType}, Debit account: {$debitAccountCode}");
                self::$lastError = "Akun bagan akun belum lengkap untuk koperasi ini (kas/bank {$debitAccountCode}, penjualan {$penjualanAccountCode}, HPP {$accountCodes['hpp']}, persediaan {$accountCodes['persediaan']}).";

                return null;
            }

            // Barang titipan anggota bukan penjualan koperasi: bagian koperasi ke 4110, hak penitip ke 2107, tanpa HPP.
            $consignment = self::consignmentTotals($posTransaction);
            $consignmentIncomeAccount = $consignment === null ? null : self::accountFor(AccountCodes::PENDAPATAN_KONSINYASI, $posTransaction->cooperative_id);
            $consignmentPayableAccount = $consignment === null ? null : self::accountFor(AccountCodes::UTANG_KONSINYASI, $posTransaction->cooperative_id);

            if ($consignment !== null && (! $consignmentIncomeAccount || ! $consignmentPayableAccount)) {
                self::$lastError = 'Akun konsinyasi belum lengkap untuk koperasi ini (pendapatan '.AccountCodes::PENDAPATAN_KONSINYASI.', utang '.AccountCodes::UTANG_KONSINYASI.').';

                return null;
            }

            // Calculate total cost (HPP) from details
            // If cost_price is null or 0, try to get from product's purchase_price
            $totalCost = $posTransaction->details->whereNotIn('id', $consignment['detail_ids'] ?? [])->sum(function ($detail) {
                $costPrice = $detail->cost_price ?? 0;

                // If cost_price is 0 or null, try to get from product
                if ($costPrice <= 0 && $detail->product) {
                    $costPrice = $detail->product->purchase_price ?? 0;
                }

                $quantity = $detail->quantity ?? 0;
                $total = $costPrice * $quantity;

                Log::info("AutoJournalService: Detail #{$detail->id} - cost_price: {$detail->cost_price}, product purchase_price: ".($detail->product->purchase_price ?? 'null').", quantity: {$quantity}, total: {$total}");

                return $total;
            });

            Log::info("AutoJournalService: Found accounts for POS transaction #{$posTransaction->id}. Total amount: {$posTransaction->total_amount}, Total cost: {$totalCost}");

            Log::info("AutoJournalService: Found accounts for POS transaction #{$posTransaction->id}. Debit: {$debitAccount->code} ({$debitAccount->name}), Penjualan: {$penjualanAccount->code} ({$penjualanAccount->name})");

            // Create journal entry
            return DB::transaction(function () use ($posTransaction, $debitAccount, $penjualanAccount, $hppAccount, $persediaanAccount, $totalCost, $consignment, $consignmentIncomeAccount, $consignmentPayableAccount) {
                // Serialisasi per transaksi POS: permintaan ganda menunggu lalu melihat jurnal yang sudah ada.
                PosTransaction::withTrashed()
                    ->whereKey($posTransaction->id)
                    ->lockForUpdate()
                    ->first();

                $existingJournal = self::activePosJournals($posTransaction)->lockForUpdate()->first();

                if ($existingJournal) {
                    Log::info("AutoJournalService: Journal entry already exists for POS transaction #{$posTransaction->id}: {$existingJournal->journal_number}");

                    return $existingJournal;
                }

                $storeName = $posTransaction->store?->name ?? 'Toko';
                $amount = number_format($posTransaction->total_amount, 0, ',', '.');

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $posTransaction->cooperative_id,
                    'journal_date' => self::posSaleJournalDate($posTransaction),
                    'description' => "Penjualan POS - {$storeName} - Rp {$amount}",
                    'journal_type' => 'auto',
                    'reference_type' => PosTransaction::class,
                    'reference_id' => $posTransaction->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari transaksi POS #{$posTransaction->transaction_number}",
                ]);

                $order = 0;

                // Jurnal Penjualan: Debit Kas/Bank, Credit Penjualan.
                // Baris bernilai nol ditolak, padahal penjualan berdiskon penuh tetap punya HPP atau hak penitip.
                $isFree = (float) $posTransaction->total_amount < 0.01 && ($totalCost > 0 || ($consignment['payable'] ?? 0) > 0);

                if (! $isFree) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $debitAccount->id,
                        'debit_amount' => $posTransaction->total_amount,
                        'credit_amount' => 0,
                        'description' => $posTransaction->paymentMethod?->isMemberCredit()
                            ? 'Piutang belanja kredit anggota'
                            : 'Penerimaan Penjualan POS',
                        'order' => $order++,
                    ]);
                }

                $ownSales = round((float) $posTransaction->total_amount - ($consignment['gross'] ?? 0.0), 2);

                if (abs($ownSales) >= 0.01 || ($consignment === null && ! $isFree)) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $penjualanAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $ownSales,
                        'description' => 'Penjualan POS',
                        'order' => $order++,
                    ]);
                }

                if ($consignment !== null) {
                    // Bagian koperasi bisa minus bila penjualan offline memberi diskon melewati hak penitip.
                    if (abs($consignment['share']) >= 0.01) {
                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $consignmentIncomeAccount->id,
                            'debit_amount' => max(0.0, -$consignment['share']),
                            'credit_amount' => max(0.0, $consignment['share']),
                            'description' => 'Bagian koperasi dari barang titipan',
                            'order' => $order++,
                        ]);
                    }

                    if ($consignment['payable'] >= 0.01) {
                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $consignmentPayableAccount->id,
                            'debit_amount' => 0,
                            'credit_amount' => $consignment['payable'],
                            'description' => 'Hak penitip barang titipan',
                            'order' => $order++,
                        ]);
                    }
                }

                // Jurnal HPP: Debit HPP, Credit Persediaan (hanya jika ada cost)
                Log::info("AutoJournalService: Checking if totalCost > 0. totalCost = {$totalCost}");
                if ($totalCost > 0) {
                    Log::info("AutoJournalService: Creating HPP journal entries. HPP Account: {$hppAccount->code}, Persediaan Account: {$persediaanAccount->code}, Amount: {$totalCost}");

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $hppAccount->id,
                        'debit_amount' => $totalCost,
                        'credit_amount' => 0,
                        'description' => 'Harga Pokok Penjualan',
                        'order' => $order++,
                    ]);

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $persediaanAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $totalCost,
                        'description' => 'Pengurangan Persediaan',
                        'order' => $order++,
                    ]);
                } else {
                    Log::warning("AutoJournalService: totalCost is 0 or less, skipping HPP journal creation for POS transaction #{$posTransaction->id}");
                }

                self::assertBalanced($journalEntry);

                Log::info("Auto journal created for POS transaction #{$posTransaction->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for POS transaction #{$posTransaction->id}: ".$e->getMessage());
            self::$lastError = $e->getMessage();

            return null;
        }
    }

    /**
     * Nilai barang titipan di satu transaksi POS, dari catatan hak penitip yang masih berlaku.
     *
     * @return array{gross: float, payable: float, share: float, detail_ids: list<int>}|null Null bila tidak ada barang titipan.
     */
    private static function consignmentTotals(PosTransaction $posTransaction): ?array
    {
        $entries = ConsignmentEntry::query()
            ->where('pos_transaction_id', $posTransaction->id)
            ->get(['pos_transaction_detail_id', 'gross_amount', 'amount', 'cooperative_share']);

        return $entries->isEmpty() ? null : [
            'gross' => round((float) $entries->sum('gross_amount'), 2),
            'payable' => round((float) $entries->sum('amount'), 2),
            'share' => round((float) $entries->sum('cooperative_share'), 2),
            'detail_ids' => $entries->pluck('pos_transaction_detail_id')->unique()->values()->all(),
        ];
    }

    /** Jurnal penjualan transaksi POS, tanpa jurnal pembalik. Transaksi yang pernah dipulihkan punya lebih dari satu. */
    private static function originalPosJournals(PosTransaction $posTransaction): Builder
    {
        return JournalEntry::query()
            ->where('reference_type', PosTransaction::class)
            ->where('reference_id', $posTransaction->id)
            ->whereNull('reversal_of_id')
            ->orderBy('id');
    }

    /**
     * Jurnal penjualan yang masih berlaku: belum dibalik otomatis oleh retur, pembatalan, atau penghapusan.
     * Jurnal yang dibalik manual oleh pembukuan tetap dianggap ada, agar tidak dibuat ulang tanpa diminta.
     */
    private static function activePosJournals(PosTransaction $posTransaction): Builder
    {
        return self::originalPosJournals($posTransaction)
            ->whereDoesntHave('reversal', fn (Builder $query) => $query->where('reference_type', PosTransaction::class));
    }

    /**
     * Tanggal jurnal penjualan. Transaksi yang aktif kembali mengikuti aturan jurnal pembaliknya: belanja kredit
     * dibukukan hari ini, lainnya pada tanggal transaksi atau hari ini bila periodenya sudah dikunci.
     */
    private static function posSaleJournalDate(PosTransaction $posTransaction): CarbonInterface|string
    {
        $saleDate = $posTransaction->transaction_date ?? now()->toDateString();

        // Struk pengganti retur sebagian memakai tanggal struk asal, yang periodenya bisa sudah dikunci.
        if ($posTransaction->replaces_transaction_id === null && ! self::originalPosJournals($posTransaction)->exists()) {
            return $saleDate;
        }

        return app(AccountingPeriodLockService::class)->reversalDate(
            (int) $posTransaction->cooperative_id,
            $posTransaction->paymentMethod?->isMemberCredit() ? now() : $saleDate,
            'Pembukuan ulang penjualan',
        )->toDateString();
    }

    /**
     * Create reversal journal entry for POS transaction (idempotent & terkunci).
     */
    public static function reverseFromPosTransaction(PosTransaction $posTransaction): ?JournalEntry
    {
        try {
            // Kunci baris transaksi POS agar dua permintaan return/hapus bersamaan diproses berurutan,
            // sehingga hanya satu jurnal pembalik yang dibuat.
            return DB::transaction(function () use ($posTransaction): ?JournalEntry {
                PosTransaction::withTrashed()
                    ->whereKey($posTransaction->id)
                    ->lockForUpdate()
                    ->first();

                // Jurnal yang masih berlaku; bila semuanya sudah dibalik, yang terakhir (pembaliknya dikembalikan di bawah).
                $originalJournal = self::activePosJournals($posTransaction)->lockForUpdate()->first()
                    ?? self::originalPosJournals($posTransaction)->reorder('id', 'desc')->lockForUpdate()->first();

                if (! $originalJournal) {
                    Log::info("No journal entry found to reverse for POS transaction #{$posTransaction->id}");

                    return null;
                }

                // Cek apakah jurnal asli ini sudah pernah dibalik
                $existingReversal = JournalEntry::where('reversal_of_id', $originalJournal->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($existingReversal) {
                    Log::info("Reversal journal already exists for POS transaction #{$posTransaction->id}");

                    return $existingReversal;
                }
                // Retur belanja kredit dibukukan pada hari retur, karena piutangnya berkurang saat itu.
                $posTransaction->loadMissing('paymentMethod');
                $journalDate = $posTransaction->paymentMethod?->isMemberCredit()
                    ? now()->toDateString()
                    : $originalJournal->journal_date;

                // Create reversal journal entry
                $reversalJournal = self::createReversalOf($originalJournal, [
                    'cooperative_id' => $posTransaction->cooperative_id,
                    'journal_date' => $journalDate,
                    'description' => 'Pembalikan: '.$originalJournal->description,
                    'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
                    'reference_type' => PosTransaction::class,
                    'reference_id' => $posTransaction->id,
                    'status' => 'draft',
                    'notes' => "Pembalikan jurnal otomatis dari transaksi POS #{$posTransaction->transaction_number}",
                ]);

                Log::info("Reversal journal created for POS transaction #{$posTransaction->id}: {$reversalJournal->journal_number}");

                return $reversalJournal;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create reversal journal for POS transaction #{$posTransaction->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Get account codes based on store type
     */
    private static function getAccountCodesForStoreType(string $storeType): array
    {
        return match (strtolower($storeType)) {
            'gerai_sembako', 'sembako' => [
                'penjualan_anggota' => '4101', // Penjualan Usaha Gerai pada Anggota
                'penjualan_non_anggota' => '4102', // Penjualan Usaha Gerai non Anggota
                'hpp' => '5101', // Harga Pokok Penjualan Usaha Gerai
                'persediaan' => '1111', // Persediaan Barang Dagang Gerai
            ],
            'apotek' => [
                'penjualan_anggota' => '4101', // Default ke Gerai (apotek bisa menggunakan akun yang sama)
                'penjualan_non_anggota' => '4102', // Default ke Gerai
                'hpp' => '5101', // Default ke Gerai
                'persediaan' => '1111', // Default ke Gerai
            ],
            'logistik', 'hasil_pertanian' => [
                'penjualan_anggota' => '4103', // Penjualan Usaha Pertanian pada Anggota
                'penjualan_non_anggota' => '4104', // Penjualan Usaha Pertanian non Anggota
                'hpp' => '5102', // Harga Pokok Penjualan Usaha Pertanian
                'persediaan' => '1112', // Persediaan Barang Dagang Pertanian
            ],
            default => [
                'penjualan_anggota' => '4101', // Default to Gerai Sembako
                'penjualan_non_anggota' => '4102',
                'hpp' => '5101',
                'persediaan' => '1111',
            ],
        };
    }

    /**
     * Create journal entry from inventory transaction
     */
    public static function createFromInventory(Inventory $inventory, bool $forceCreate = false, ?JournalEntry $replace = null): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for inventory #{$inventory->id}");

            // Check if journal already exists for this inventory (exclude reversal journals)
            if (! $forceCreate && ! $replace) {
                $existingJournal = JournalEntry::where('reference_type', Inventory::class)
                    ->where('reference_id', $inventory->id)
                    ->whereNull('reversal_of_id')
                    ->first();

                if ($existingJournal) {
                    Log::info("AutoJournalService: Journal entry already exists for inventory #{$inventory->id}: {$existingJournal->journal_number}");

                    return $existingJournal;
                }
            }

            // Load relationships
            $inventory->load(['store', 'inventoryItems.product']);
            Log::info("AutoJournalService: Loaded relationships for inventory #{$inventory->id}");

            // Get account codes based on store type
            $storeType = strtolower((string) ($inventory->store?->store_type ?? 'gerai_sembako'));
            $accountCodes = self::getAccountCodesForStoreType($storeType);

            $persediaanAccount = self::accountFor($accountCodes['persediaan'], $inventory->cooperative_id);
            $hppAccount = self::accountFor($accountCodes['hpp'], $inventory->cooperative_id);

            // Determine cash/bank/utang account based on payment method type
            $paymentMethodType = strtolower($inventory->payment_method_type ?? 'cash');
            $paymentAccountCode = match ($paymentMethodType) {
                'bank' => '1102', // Bank
                'utang' => '2115', // Utang Lainnya
                'cash' => '1101', // Kas
                default => '1101', // Default ke Kas
            };
            $paymentAccount = self::accountFor($paymentAccountCode, $inventory->cooperative_id);

            $bebanAccount = self::accountFor('5401', $inventory->cooperative_id); // Beban Lainnya

            if (! $persediaanAccount || ! $hppAccount || ! $paymentAccount || ! $bebanAccount) {
                Log::error("AutoJournalService: One or more accounts not found for inventory #{$inventory->id}");

                return null;
            }

            // Adjustment inventory: jurnal penyesuaian persediaan berbasis selisih qty (stok sebelum vs stok akhir).
            if ($inventory->type === 'adjustment') {
                [$increaseTotal, $decreaseTotal] = self::calculateInventoryAdjustmentTotals($inventory);
                $total = $increaseTotal + $decreaseTotal;

                if ($total <= 0) {
                    Log::info("AutoJournalService: Adjustment total is 0 for inventory #{$inventory->id}, skipping journal creation");

                    return null;
                }

                Log::info("AutoJournalService: Adjustment totals for inventory #{$inventory->id}. Increase: {$increaseTotal}, Decrease: {$decreaseTotal}, Total: {$total}");

                return DB::transaction(function () use ($inventory, $persediaanAccount, $hppAccount, $increaseTotal, $decreaseTotal, $total, $replace) {
                    $storeName = $inventory->store?->name ?? 'Toko';
                    $typeLabel = $inventory->type_label;
                    $sourceLabel = $inventory->source_label;
                    $amount = number_format($total, 0, ',', '.');

                    $journalEntry = self::saveInventoryJournal($replace, [
                        'cooperative_id' => $inventory->cooperative_id,
                        'journal_date' => $inventory->purchased_at?->toDateString()
                            ?? $inventory->created_at?->toDateString()
                            ?? now()->toDateString(),
                        'description' => "Transaksi Inventory - {$typeLabel} ({$sourceLabel}) - {$storeName} - Rp {$amount}",
                        'journal_type' => 'auto',
                        'reference_type' => Inventory::class,
                        'reference_id' => $inventory->id,
                        'status' => 'draft',
                        'notes' => "Jurnal otomatis dari transaksi inventory #{$inventory->reference_number}",
                    ]);

                    $order = 0;

                    // Adjustment turun: Debit HPP/Beban, Credit Persediaan
                    if ($decreaseTotal > 0) {
                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $hppAccount->id,
                            'debit_amount' => $decreaseTotal,
                            'credit_amount' => 0,
                            'description' => 'Penyesuaian Persediaan (Turun) - Beban/HPP',
                            'order' => $order++,
                        ]);

                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $persediaanAccount->id,
                            'debit_amount' => 0,
                            'credit_amount' => $decreaseTotal,
                            'description' => 'Penyesuaian Persediaan (Turun) - Persediaan',
                            'order' => $order++,
                        ]);
                    }

                    // Adjustment naik: Debit Persediaan, Credit HPP/Beban (mengurangi beban)
                    if ($increaseTotal > 0) {
                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $persediaanAccount->id,
                            'debit_amount' => $increaseTotal,
                            'credit_amount' => 0,
                            'description' => 'Penyesuaian Persediaan (Naik) - Persediaan',
                            'order' => $order++,
                        ]);

                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $hppAccount->id,
                            'debit_amount' => 0,
                            'credit_amount' => $increaseTotal,
                            'description' => 'Penyesuaian Persediaan (Naik) - Koreksi HPP/Beban',
                            'order' => $order++,
                        ]);
                    }

                    Log::info("Auto journal created for inventory #{$inventory->id}: {$journalEntry->journal_number}");

                    return $journalEntry;
                });
            }

            // Calculate total from items if total is 0
            // Barang keluar selalu dihitung dari baris, karena harganya baru diketahui setelah FIFO terpakai.
            $total = $inventory->type === 'out' ? 0 : $inventory->total;
            // Barang masuk dalam satuan beli: nilai jurnal = jumlah nilai nota, bukan harga dasar yang dibulatkan.
            if ($inventory->type === 'in' && $inventory->inventoryItems->contains(fn ($item) => $item->line_total !== null)) {
                $total = 0;
            }
            if ($total == 0) {
                $total = $inventory->inventoryItems->sum(fn ($item) => $item->lineTotal());
            }

            if ($total == 0) {
                Log::info("AutoJournalService: Total is 0 for inventory #{$inventory->id}, skipping journal creation");

                return null;
            }

            Log::info("AutoJournalService: Found accounts for inventory #{$inventory->id}. Type: {$inventory->type}, Total: {$total}, Payment Method Type: {$paymentMethodType}");

            // Create journal entry
            return DB::transaction(function () use ($inventory, $persediaanAccount, $paymentAccount, $bebanAccount, $total, $paymentMethodType, $replace) {
                $storeName = $inventory->store?->name ?? 'Toko';
                $typeLabel = $inventory->type_label;
                $sourceLabel = $inventory->source_label;
                $amount = number_format($total, 0, ',', '.');

                $journalEntry = self::saveInventoryJournal($replace, [
                    'cooperative_id' => $inventory->cooperative_id,
                    'journal_date' => $inventory->purchased_at?->toDateString()
                        ?? $inventory->created_at?->toDateString()
                        ?? now()->toDateString(),
                    'description' => "Transaksi Inventory - {$typeLabel} ({$sourceLabel}) - {$storeName} - Rp {$amount}",
                    'journal_type' => 'auto',
                    'reference_type' => Inventory::class,
                    'reference_id' => $inventory->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari transaksi inventory #{$inventory->reference_number}",
                ]);

                if ($inventory->type === 'in') {
                    // Stock In: Debit Persediaan, Credit Kas/Bank/Utang (based on payment method type)
                    $paymentLabel = match ($paymentMethodType) {
                        'bank' => 'Bank Transfer',
                        'utang' => 'Utang/Kredit',
                        'cash' => 'Tunai',
                        default => 'Tunai',
                    };

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $persediaanAccount->id,
                        'debit_amount' => $total,
                        'credit_amount' => 0,
                        'description' => "Pembelian Persediaan - {$sourceLabel}",
                        'order' => 0,
                    ]);

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $paymentAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $total,
                        'description' => "Pembayaran Pembelian Persediaan ({$paymentLabel})",
                        'order' => 1,
                    ]);
                } elseif ($inventory->type === 'out') {
                    // Stock Out: Debit Beban, Credit Persediaan
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $bebanAccount->id,
                        'debit_amount' => $total,
                        'credit_amount' => 0,
                        'description' => "Kerugian Persediaan - {$sourceLabel}",
                        'order' => 0,
                    ]);

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $persediaanAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $total,
                        'description' => "Pengurangan Persediaan - {$sourceLabel}",
                        'order' => 1,
                    ]);
                }

                Log::info("Auto journal created for inventory #{$inventory->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for inventory #{$inventory->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Buat jurnal inventory baru, atau tulis ulang jurnal draft yang sama (nomornya tetap).
     *
     * @param  array<string, mixed>  $attributes
     */
    private static function saveInventoryJournal(?JournalEntry $replace, array $attributes): JournalEntry
    {
        if (! $replace) {
            return JournalEntry::create($attributes);
        }

        $replace->update($attributes);
        $replace->details()->delete();

        return $replace;
    }

    /**
     * Hitung nilai adjustment: naik dan turun berdasarkan stock(before) vs quantity(after).
     *
     * @return array{0: float, 1: float} [increaseTotal, decreaseTotal]
     */
    private static function calculateInventoryAdjustmentTotals(Inventory $inventory): array
    {
        $inventory->refresh();
        $inventory->loadMissing(['inventoryItems']);

        $increase = 0.0;
        $decrease = 0.0;

        foreach ($inventory->inventoryItems as $item) {
            $before = (int) ($item->stock ?? 0);
            $after = (int) ($item->quantity ?? 0);
            $deltaQty = $after - $before;

            $unitCost = (float) ($item->cost_price ?? 0);
            if ($unitCost <= 0 || $deltaQty === 0) {
                continue;
            }

            $value = abs($deltaQty) * $unitCost;
            if ($deltaQty > 0) {
                $increase += $value;
            } else {
                $decrease += $value;
            }
        }

        return [round($increase, 2), round($decrease, 2)];
    }

    /**
     * Create reversal journal entry for inventory
     */
    public static function reverseFromInventory(Inventory $inventory, ?JournalEntry $originalJournal = null): ?JournalEntry
    {
        try {
            // Find original journal entry if not provided
            if (! $originalJournal) {
                $originalJournal = JournalEntry::where('reference_type', Inventory::class)
                    ->where('reference_id', $inventory->id)
                    ->whereNull('reversal_of_id')
                    ->first();
            }

            if (! $originalJournal) {
                Log::info("No journal entry found to reverse for inventory #{$inventory->id}");

                return null;
            }

            // Check if reversal already exists for this specific original journal
            $existingReversal = JournalEntry::where('reversal_of_id', $originalJournal->id)
                ->first();

            if ($existingReversal) {
                Log::info("Reversal journal already exists for inventory #{$inventory->id}");

                return $existingReversal;
            }

            // Create reversal journal entry
            return DB::transaction(function () use ($inventory, $originalJournal) {
                $reversalJournal = self::createReversalOf($originalJournal, [
                    'cooperative_id' => $inventory->cooperative_id,
                    'journal_date' => $originalJournal->journal_date,
                    'description' => 'Pembalikan: '.$originalJournal->description,
                    'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
                    'reference_type' => Inventory::class,
                    'reference_id' => $inventory->id,
                    'status' => 'draft',
                    'notes' => "Pembalikan jurnal otomatis dari transaksi inventory #{$inventory->reference_number}. Reversal dari jurnal #{$originalJournal->journal_number}",
                ]);

                Log::info("Reversal journal created for inventory #{$inventory->id}: {$reversalJournal->journal_number}");

                return $reversalJournal;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create reversal journal for inventory #{$inventory->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create journal entry from Order (Marketplace)
     */
    public static function createFromOrder(Order $order): ?JournalEntry
    {
        self::$lastError = null;

        $journal = self::buildOrderJournal($order);

        JournalFailureService::track($order, JournalFailure::KIND_ORDER_SALE, $journal, self::$lastError);

        return $journal;
    }

    private static function buildOrderJournal(Order $order): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for order #{$order->id}");

            // Check if journal already exists for this order
            $existingJournal = JournalEntry::where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for order #{$order->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load relationships
            $order->load(['paymentMethod', 'orderDetails.product.store']);
            Log::info("AutoJournalService: Loaded relationships for order #{$order->id}");
            Log::info('AutoJournalService: Order details count: '.$order->orderDetails->count());

            if ($order->orderDetails->count() === 0) {
                Log::warning("AutoJournalService: No order details found for order #{$order->id}");
                self::$lastError = 'Pesanan belum punya detail barang.';

                return null;
            }

            // Get payment method type to determine debit account
            $paymentMethodType = $order->paymentMethod?->type ?? 'cash';
            // Dibayar dengan saldo simpanan: yang berkurang adalah simpanan anggota (utang koperasi), bukan kas.
            $debitAccountCode = $paymentMethodType === PaymentMethod::TYPE_SAVING_BALANCE
                ? self::savingBalanceDebitCode($order)
                : self::getDebitAccountCode($paymentMethodType); // Kas atau Bank

            Log::info("AutoJournalService: Payment method type: {$paymentMethodType}, Debit account: {$debitAccountCode}");

            $kasAccount = self::accountFor($debitAccountCode, $order->cooperative_id);

            // Get store type from first order detail (assuming all items from same store type)
            // If multiple stores, we'll use the first one's store type
            $firstDetail = $order->orderDetails->first();
            $storeType = strtolower((string) ($firstDetail->store?->store_type ?? 'gerai_sembako'));
            $accountCodes = self::getAccountCodesForStoreType($storeType);

            // Determine if customer is member or not
            $isMember = ! empty($order->member_id);
            $penjualanAccountCode = $isMember
              ? $accountCodes['penjualan_anggota']
              : $accountCodes['penjualan_non_anggota'];

            Log::info('AutoJournalService: Customer is '.($isMember ? 'member' : 'non-member').", Penjualan account: {$penjualanAccountCode}");

            $penjualanAccount = self::accountFor($penjualanAccountCode, $order->cooperative_id);
            $hppAccount = self::accountFor($accountCodes['hpp'], $order->cooperative_id);
            $persediaanAccount = self::accountFor($accountCodes['persediaan'], $order->cooperative_id);

            // Get Pendapatan Jasa Kurir account (4111) for cooperative share
            $jasaKurirAccount = self::accountFor('4111', $order->cooperative_id);

            // Get Hutang Kurir account (2116) for courier share liability
            // Note: This account should be created manually if not exists
            $hutangKurirAccount = self::accountFor('2116', $order->cooperative_id);

            // Calculate subtotal and delivery fee
            $deliveryFee = (float) ($order->delivery_fee ?? 0);
            $subtotal = $order->total_amount - $deliveryFee - ($order->admin_fee ?? 0) + ($order->discount ?? 0);

            // Get delivery setting untuk profit sharing
            $deliverySetting = DeliverySetting::where('cooperative_id', $order->cooperative_id)
                ->where('is_active', true)
                ->first();

            // Calculate profit sharing
            $courierSharePercentage = $deliverySetting ? (float) $deliverySetting->courier_share_percentage : 100.00;
            $courierShare = ($deliveryFee * $courierSharePercentage) / 100;
            $cooperativeShare = $deliveryFee - $courierShare;

            if (! $kasAccount || ! $penjualanAccount || ! $hppAccount || ! $persediaanAccount) {
                Log::error("AutoJournalService: One or more accounts not found for order #{$order->id}. Store type: {$storeType}, Payment method: {$paymentMethodType}");
                self::$lastError = "Akun bagan akun belum lengkap untuk koperasi ini (kas/bank {$debitAccountCode}, penjualan {$penjualanAccountCode}, HPP {$accountCodes['hpp']}, persediaan {$accountCodes['persediaan']}).";

                return null;
            }

            if ($deliveryFee > 0 && ! $jasaKurirAccount) {
                Log::warning('AutoJournalService: Pendapatan Jasa Kurir account (4111) not found, delivery fee will be included in penjualan');
            }

            if ($courierShare > 0 && ! $hutangKurirAccount) {
                Log::warning("AutoJournalService: Hutang Kurir account (2116) not found, courier share will not be journaled. Please create account with code 2116 and name containing 'Kurir'");
            }

            // Calculate total cost (HPP) dari detail: cost_price FIFO saat checkout, fallback purchase_price.
            $totalCost = $order->orderDetails->sum(function ($detail) {
                $costPrice = $detail->cost_price ?? null;
                if ($costPrice === null || (float) $costPrice <= 0) {
                    $costPrice = $detail->product->purchase_price ?? 0;
                }
                $quantity = $detail->quantity ?? 0;
                $total = (float) $costPrice * $quantity;

                Log::info("AutoJournalService: OrderDetail #{$detail->id} - cost_price: ".($detail->cost_price ?? 'null').', purchase_price: '.($detail->product->purchase_price ?? 'null').", quantity: {$quantity}, total: {$total}");

                return $total;
            });

            Log::info("AutoJournalService: Found accounts for order #{$order->id}. Total amount: {$order->total_amount}, Subtotal: {$subtotal}, Delivery fee: {$deliveryFee}, Courier share: {$courierShare} ({$courierSharePercentage}%), Cooperative share: {$cooperativeShare}, Total cost: {$totalCost}");

            // Create journal entry
            return DB::transaction(function () use ($order, $kasAccount, $penjualanAccount, $hppAccount, $persediaanAccount, $jasaKurirAccount, $hutangKurirAccount, $totalCost, $deliveryFee, $courierShare, $cooperativeShare, $courierSharePercentage) {
                $amount = number_format($order->total_amount, 0, ',', '.');

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $order->cooperative_id,
                    'journal_date' => $order->order_date ?? now()->toDateString(),
                    'description' => "Penjualan Marketplace - {$order->order_number} - Rp {$amount}",
                    'journal_type' => 'auto',
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari order marketplace #{$order->order_number}",
                ]);

                $orderIndex = 0;

                // Jurnal: Debit Kas/Bank (total_amount), Credit Penjualan (subtotal) + Credit Pendapatan Jasa Kurir (cooperative_share)
                // Debit: Bank/Kas = total_amount (penerimaan penuh dari customer)
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $kasAccount->id,
                    'debit_amount' => $order->total_amount,
                    'credit_amount' => 0,
                    'description' => 'Penerimaan Penjualan Marketplace',
                    'order' => $orderIndex++,
                ]);

                // Ongkir hanya dipisah ke akun jasa kurir / hutang kurir bila akunnya ada. Sisanya selalu masuk
                // Penjualan, sehingga total kredit sama dengan total_amount (debit) apa pun isi bagan akun.
                $cooperativeCredit = ($deliveryFee > 0 && $jasaKurirAccount) ? round($cooperativeShare, 2) : 0.0;
                $courierCredit = ($deliveryFee > 0 && $hutangKurirAccount) ? round($courierShare, 2) : 0.0;
                $penjualanAmount = round((float) $order->total_amount - $cooperativeCredit - $courierCredit, 2);

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $penjualanAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $penjualanAmount,
                    'description' => 'Penjualan Marketplace',
                    'order' => $orderIndex++,
                ]);

                // Bagian koperasi dari ongkir masuk ke Pendapatan Jasa Kurir (4111).
                if ($cooperativeCredit > 0) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $jasaKurirAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $cooperativeCredit,
                        'description' => 'Pendapatan Jasa Kurir/Distribusi (Bagian Koperasi)',
                        'order' => $orderIndex++,
                    ]);
                }

                // Bagian kurir masuk ke Hutang Kurir (2116): belum dibayar, masih di wallet kurir.
                if ($courierCredit > 0) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $hutangKurirAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $courierCredit,
                        'description' => "Hutang Kurir - Bagian Kurir ({$courierSharePercentage}%)",
                        'order' => $orderIndex++,
                    ]);
                }

                // Jurnal HPP: Debit HPP, Credit Persediaan (hanya jika ada cost)
                Log::info("AutoJournalService: Checking if totalCost > 0. totalCost = {$totalCost}");
                if ($totalCost > 0) {
                    Log::info("AutoJournalService: Creating HPP journal entries. HPP Account: {$hppAccount->code}, Persediaan Account: {$persediaanAccount->code}, Amount: {$totalCost}");

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $hppAccount->id,
                        'debit_amount' => $totalCost,
                        'credit_amount' => 0,
                        'description' => 'Harga Pokok Penjualan',
                        'order' => $orderIndex++,
                    ]);

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $persediaanAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $totalCost,
                        'description' => 'Pengurangan Persediaan',
                        'order' => $orderIndex++,
                    ]);
                } else {
                    Log::warning("AutoJournalService: totalCost is 0 or less, skipping HPP journal creation for order #{$order->id}");
                }

                self::assertBalanced($journalEntry);

                Log::info("Auto journal created for order #{$order->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for order #{$order->id}: ".$e->getMessage());
            self::$lastError = $e->getMessage();

            return null;
        }
    }

    /**
     * Create reversal journal entry for Order
     */
    public static function reverseFromOrder(Order $order): ?JournalEntry
    {
        try {
            // Find original journal entry
            $originalJournal = JournalEntry::where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->whereNull('reversal_of_id')
                ->first();

            if (! $originalJournal) {
                Log::info("No journal entry found to reverse for order #{$order->id}");

                return null;
            }

            // Check if reversal already exists
            $existingReversal = JournalEntry::where('reversal_of_id', $originalJournal->id)
                ->first();

            if ($existingReversal) {
                Log::info("Reversal journal already exists for order #{$order->id}");

                return $existingReversal;
            }

            // Create reversal journal entry
            return DB::transaction(function () use ($order, $originalJournal) {
                $reversalJournal = self::createReversalOf($originalJournal, [
                    'cooperative_id' => $order->cooperative_id,
                    'journal_date' => $originalJournal->journal_date,
                    'description' => 'Pembalikan: '.$originalJournal->description,
                    'journal_type' => 'auto',
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'status' => 'draft',
                    'notes' => "Pembalikan jurnal otomatis dari order #{$order->order_number}. Reversal dari jurnal #{$originalJournal->journal_number}",
                ]);

                Log::info("Reversal journal created for order #{$order->id}: {$reversalJournal->journal_number}");

                return $reversalJournal;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create reversal journal for order #{$order->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create journal entry from fixed asset purchase
     */
    public static function createFromFixedAsset(FixedAsset $fixedAsset): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for fixed asset #{$fixedAsset->id}");

            // Check if journal already exists for this asset purchase
            $existingJournal = JournalEntry::where('reference_type', FixedAsset::class)
                ->where('reference_id', $fixedAsset->id)
                ->where('notes', 'LIKE', '%Pembelian Aset%')
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for fixed asset purchase #{$fixedAsset->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load required relationships
            $fixedAsset->load(['chartOfAccount']);

            if (! $fixedAsset->chartOfAccount) {
                Log::error("AutoJournalService: Chart of account not found for fixed asset #{$fixedAsset->id}.");

                return null;
            }

            // Get payment method type
            $paymentMethodType = strtolower($fixedAsset->payment_method_type ?? 'cash');
            Log::info("AutoJournalService: Payment method type for fixed asset #{$fixedAsset->id}: {$paymentMethodType}");

            // Map payment method type to credit account code
            $creditAccountCode = match ($paymentMethodType) {
                'bank' => '1102', // Bank
                'utang' => '2115', // Utang Lainnya (untuk pembelian aset dengan kredit)
                'cash' => '1101', // Kas
                default => '1101', // Default ke Kas
            };

            $debitAccountCode = $fixedAsset->chartOfAccount->code; // Akun Aset Tetap

            Log::info("AutoJournalService: Account codes - Debit: {$debitAccountCode}, Credit: {$creditAccountCode}");

            $debitAccount = self::accountFor($debitAccountCode, $fixedAsset->cooperative_id);
            $creditAccount = self::accountFor($creditAccountCode, $fixedAsset->cooperative_id);

            if (! $debitAccount) {
                Log::error("AutoJournalService: Debit account not found for fixed asset #{$fixedAsset->id}. Account code: {$debitAccountCode}");

                return null;
            }

            if (! $creditAccount) {
                Log::error("AutoJournalService: Credit account not found for fixed asset #{$fixedAsset->id}. Account code: {$creditAccountCode}");

                return null;
            }

            Log::info("AutoJournalService: Found accounts for fixed asset #{$fixedAsset->id}. Debit: {$debitAccount->code} ({$debitAccount->name}), Credit: {$creditAccount->code} ({$creditAccount->name})");

            // Create journal entry
            return DB::transaction(function () use ($fixedAsset, $debitAccount, $creditAccount, $paymentMethodType) {
                $amount = number_format($fixedAsset->purchase_price, 0, ',', '.');

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $fixedAsset->cooperative_id,
                    'journal_date' => $fixedAsset->purchase_date ?? now()->toDateString(),
                    'description' => "Pembelian Aset Tetap - {$fixedAsset->asset_name} - Rp {$amount}",
                    'journal_type' => 'auto',
                    'reference_type' => FixedAsset::class,
                    'reference_id' => $fixedAsset->id,
                    'status' => 'draft', // Default draft, perlu approval
                    'notes' => "Jurnal otomatis pembelian aset tetap #{$fixedAsset->asset_code}",
                ]);

                // Create journal details
                // Debit: Aset Tetap
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $debitAccount->id,
                    'debit_amount' => $fixedAsset->purchase_price,
                    'credit_amount' => 0,
                    'description' => "Pembelian {$fixedAsset->asset_name}",
                    'order' => 0,
                ]);

                // Credit: Kas/Bank/Utang
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $creditAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $fixedAsset->purchase_price,
                    'description' => "Pembayaran {$fixedAsset->asset_name} ({$paymentMethodType})",
                    'order' => 1,
                ]);

                Log::info("AutoJournalService: Created journal entry #{$journalEntry->journal_number} for fixed asset purchase #{$fixedAsset->id}.");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("AutoJournalService: Error creating journal entry for fixed asset #{$fixedAsset->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create journal entry from courier withdrawal when disbursed
     */
    public static function createFromCourierWithdrawal(CourierWithdrawal $withdrawal): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for courier withdrawal #{$withdrawal->id}");

            // Check if journal already exists for this withdrawal
            $existingJournal = JournalEntry::where('reference_type', CourierWithdrawal::class)
                ->where('reference_id', $withdrawal->id)
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for courier withdrawal #{$withdrawal->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Load relationships
            $withdrawal->load(['courier', 'courierBank']);
            Log::info("AutoJournalService: Loaded relationships for courier withdrawal #{$withdrawal->id}");

            // Account codes for courier withdrawal disbursement
            // Debit: Hutang Kurir (2116) - mengurangi hutang
            // Credit: Kas (1101) atau Bank (1102) - berdasarkan payment_method
            // Catatan: Beban tidak dicatat saat withdrawal karena beban sudah diakui saat order (accrual basis)
            // atau bisa dicatat sebagai expense saat order jika menggunakan accrual basis penuh

            $hutangKurirAccountCode = '2116'; // Hutang Kurir

            // Tentukan akun berdasarkan payment_method
            $paymentMethod = strtolower($withdrawal->payment_method ?? 'transfer');
            $cashBankAccountCode = $paymentMethod === 'cash' ? '1101' : '1102'; // Kas untuk tunai, Bank untuk transfer

            $hutangKurirAccount = self::accountFor($hutangKurirAccountCode, $withdrawal->cooperative_id);
            $cashBankAccount = self::accountFor($cashBankAccountCode, $withdrawal->cooperative_id);

            if (! $hutangKurirAccount) {
                Log::error("AutoJournalService: Hutang Kurir account (2116) not found for withdrawal #{$withdrawal->id}");

                return null;
            }

            if (! $cashBankAccount) {
                Log::error("AutoJournalService: Cash/Bank account ({$cashBankAccountCode}) not found for withdrawal #{$withdrawal->id}");

                return null;
            }

            $amount = (float) $withdrawal->amount;

            Log::info("AutoJournalService: Found accounts for withdrawal #{$withdrawal->id}. Payment method: {$paymentMethod}, Account: {$cashBankAccountCode}, Amount: {$amount}");

            // Create journal entry
            return DB::transaction(function () use ($withdrawal, $hutangKurirAccount, $cashBankAccount, $paymentMethod, $amount) {
                $courierName = $withdrawal->courier->name ?? 'Kurir';
                $amountFormatted = number_format($amount, 0, ',', '.');

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $withdrawal->cooperative_id,
                    'journal_date' => $withdrawal->disbursement_date ?? now()->toDateString(),
                    'description' => "Pencairan Penarikan Kurir - {$courierName} - Rp {$amountFormatted}",
                    'journal_type' => 'auto',
                    'reference_type' => CourierWithdrawal::class,
                    'reference_id' => $withdrawal->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari pencairan penarikan kurir #{$withdrawal->withdrawal_number}",
                ]);

                $orderIndex = 0;

                // Debit: Hutang Kurir (mengurangi hutang)
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $hutangKurirAccount->id,
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'description' => "Pembayaran Hutang Kurir - {$withdrawal->withdrawal_number}",
                    'order' => $orderIndex++,
                ]);

                // Credit: Kas/Bank (pembayaran ke kurir)
                $paymentMethodLabel = $paymentMethod === 'cash' ? 'Tunai' : 'Transfer Bank';
                $description = $paymentMethod === 'cash'
                  ? "Pembayaran Tunai ke Kurir - {$withdrawal->withdrawal_number}"
                  : "Transfer ke Kurir - {$withdrawal->withdrawal_number}";

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $cashBankAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'description' => $description,
                    'order' => $orderIndex++,
                ]);

                Log::info("AutoJournalService: Created journal entry #{$journalEntry->journal_number} for courier withdrawal #{$withdrawal->id}.");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("AutoJournalService: Error creating journal entry for courier withdrawal #{$withdrawal->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create journal entry from Program Transaction (Program Tabungan)
     *
     * Debit  : Kas/Bank (1101/1102) - setoran / pencairan tunai
     * Credit : 2201 - Simpanan Berjangka Anggota (kewajiban program tabungan)
     *
     * - transaction_type = 'deposit'    -> Debit Kas/Bank, Credit 2201
     * - transaction_type = 'withdrawal' -> Debit 2201, Credit Kas/Bank
     */
    public static function createFromProgramTransaction(ProgramTransaction $transaction): ?JournalEntry
    {
        try {
            Log::info("AutoJournalService: Starting journal creation for program transaction #{$transaction->id}");

            // Check if journal already exists for this transaction
            $existingJournal = JournalEntry::where('reference_type', ProgramTransaction::class)
                ->where('reference_id', $transaction->id)
                ->first();

            if ($existingJournal) {
                Log::info("AutoJournalService: Journal entry already exists for program transaction #{$transaction->id}: {$existingJournal->journal_number}");

                return $existingJournal;
            }

            // Hanya buat jurnal untuk transaksi yang sudah dikonfirmasi
            if (! $transaction->isConfirmed()) {
                Log::info("AutoJournalService: Program transaction #{$transaction->id} is not confirmed. Skipping journal creation.");

                return null;
            }

            // Load relationships
            $transaction->load(['paymentMethod', 'programAccount.member']);

            $transactionType = strtolower((string) $transaction->transaction_type); // deposit / withdrawal
            $amount = (float) $transaction->amount;

            if ($amount <= 0) {
                Log::warning("AutoJournalService: Program transaction #{$transaction->id} has non-positive amount ({$amount}). Skipping journal creation.");

                return null;
            }

            // Tentukan akun kas/bank dari payment method type
            $paymentMethodType = strtolower($transaction->paymentMethod?->type ?? 'cash');
            $cashAccountCode = self::getDebitAccountCode($paymentMethodType); // 1101 / 1102

            // Akun kewajiban program tabungan: 2201 - Simpanan Berjangka Anggota
            $programLiabilityCode = '2201';

            $cashAccount = self::accountFor($cashAccountCode, $transaction->cooperative_id);
            $liabilityAccount = self::accountFor($programLiabilityCode, $transaction->cooperative_id);

            if (! $cashAccount || ! $liabilityAccount) {
                Log::error("AutoJournalService: One or more accounts not found for program transaction #{$transaction->id}. Cash: {$cashAccountCode}, Liability: {$programLiabilityCode}");

                return null;
            }

            Log::info("AutoJournalService: Found accounts for program transaction #{$transaction->id}. Cash: {$cashAccount->code}, Liability: {$liabilityAccount->code}, Type: {$transactionType}, Amount: {$amount}");

            return DB::transaction(function () use ($transaction, $transactionType, $amount, $cashAccount, $liabilityAccount) {
                $memberName = $transaction->programAccount?->member?->full_name ?? 'Anggota';
                $amountFormatted = number_format($amount, 0, ',', '.');

                $description = match ($transactionType) {
                    'deposit' => "Setoran Program Tabungan - {$memberName} - Rp {$amountFormatted}",
                    'withdrawal' => "Pencairan Program Tabungan - {$memberName} - Rp {$amountFormatted}",
                    default => "Transaksi Program Tabungan - {$memberName} - Rp {$amountFormatted}",
                };

                $journalEntry = JournalEntry::create([
                    'cooperative_id' => $transaction->cooperative_id,
                    'journal_date' => $transaction->transaction_date ?? now()->toDateString(),
                    'description' => $description,
                    'journal_type' => 'auto',
                    'reference_type' => ProgramTransaction::class,
                    'reference_id' => $transaction->id,
                    'status' => 'draft',
                    'notes' => "Jurnal otomatis dari transaksi program tabungan #{$transaction->reference_number}",
                ]);

                $order = 0;

                if ($transactionType === 'deposit') {
                    // Debit: Kas/Bank
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $cashAccount->id,
                        'debit_amount' => $amount,
                        'credit_amount' => 0,
                        'description' => 'Setoran Program Tabungan',
                        'order' => $order++,
                    ]);

                    // Credit: 2201 - Simpanan Berjangka Anggota
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $liabilityAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $amount,
                        'description' => 'Kewajiban Simpanan Berjangka Anggota',
                        'order' => $order++,
                    ]);
                } elseif ($transactionType === 'withdrawal') {
                    // Debit: 2201 - Simpanan Berjangka Anggota
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $liabilityAccount->id,
                        'debit_amount' => $amount,
                        'credit_amount' => 0,
                        'description' => 'Pengurangan Simpanan Berjangka Anggota',
                        'order' => $order++,
                    ]);

                    // Credit: Kas/Bank
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journalEntry->id,
                        'chart_of_account_id' => $cashAccount->id,
                        'debit_amount' => 0,
                        'credit_amount' => $amount,
                        'description' => 'Pencairan Program Tabungan',
                        'order' => $order++,
                    ]);
                } else {
                    Log::warning("AutoJournalService: Unsupported transaction_type '{$transactionType}' for program transaction #{$transaction->id}");
                }

                Log::info("Auto journal created for program transaction #{$transaction->id}: {$journalEntry->journal_number}");

                return $journalEntry;
            });
        } catch (\Exception $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            Log::error("Failed to create auto journal for program transaction #{$transaction->id}: ".$e->getMessage());

            return null;
        }
    }
}
