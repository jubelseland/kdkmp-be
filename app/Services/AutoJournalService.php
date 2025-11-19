<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ChartOfAccount;
use App\Models\Inventory;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\SavingTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AutoJournalService
{
  /**
   * Create journal entry from saving transaction
   * 
   * @param SavingTransaction $transaction
   * @return JournalEntry|null
   */
  public static function createFromSavingTransaction(SavingTransaction $transaction): ?JournalEntry
  {
    try {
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
      $paymentMethodType = $transaction->paymentMethod?->type ?? 'cash';

      Log::info("AutoJournalService: Transaction type: {$transactionType}, Payment method: {$paymentMethodType}");

      // Handle withdrawal differently from deposit
      if ($transactionType === 'penarikan') {
        // For withdrawal: Debit Simpanan, Credit Kas/Bank
        $debitAccountCode = self::getCreditAccountCodeForSaving($transactionType); // Simpanan
        $creditAccountCode = self::getDebitAccountCode($paymentMethodType); // Kas/Bank
      } else {
        // For deposit: Debit Kas/Bank, Credit Simpanan
        $debitAccountCode = self::getDebitAccountCode($paymentMethodType); // Kas/Bank
        $creditAccountCode = self::getCreditAccountCodeForSaving($transactionType); // Simpanan
      }

      Log::info("AutoJournalService: Account codes - Debit: {$debitAccountCode}, Credit: {$creditAccountCode}");

      $debitAccount = ChartOfAccount::where('code', $debitAccountCode)->first();
      $creditAccount = ChartOfAccount::where('code', $creditAccountCode)->first();

      if (!$debitAccount) {
        Log::error("AutoJournalService: Debit account not found for saving transaction #{$transaction->id}. Account code: {$debitAccountCode}, Transaction type: {$transactionType}, Payment method: {$paymentMethodType}");
        return null;
      }

      if (!$creditAccount) {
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
      Log::error("Failed to create auto journal for saving transaction #{$transaction->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create reversal journal entry for saving transaction
   * 
   * @param SavingTransaction $transaction
   * @return JournalEntry|null
   */
  public static function reverseFromSavingTransaction(SavingTransaction $transaction): ?JournalEntry
  {
    try {
      // Find original journal entry
      $originalJournal = JournalEntry::where('reference_type', SavingTransaction::class)
        ->where('reference_id', $transaction->id)
        ->first();

      if (!$originalJournal) {
        Log::info("No journal entry found to reverse for saving transaction #{$transaction->id}");
        return null;
      }

      // Check if reversal already exists (check by notes containing "Pembalikan")
      $existingReversal = JournalEntry::where('reference_type', SavingTransaction::class)
        ->where('reference_id', $transaction->id)
        ->where('notes', 'LIKE', '%Pembalikan%')
        ->first();

      if ($existingReversal) {
        Log::info("Reversal journal already exists for saving transaction #{$transaction->id}");
        return $existingReversal;
      }

      // Load original journal details
      $originalDetails = $originalJournal->details;

      // Create reversal journal entry
      return DB::transaction(function () use ($transaction, $originalJournal, $originalDetails) {
        $reversalJournal = JournalEntry::create([
          'cooperative_id' => $transaction->cooperative_id,
          'journal_date' => now()->toDateString(),
          'description' => "Pembalikan: " . $originalJournal->description,
          'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
          'reference_type' => SavingTransaction::class,
          'reference_id' => $transaction->id,
          'status' => 'draft',
          'notes' => "Pembalikan jurnal otomatis dari transaksi simpanan #{$transaction->reference_number}",
        ]);

        // Reverse all details (swap debit and credit)
        foreach ($originalDetails as $index => $detail) {
          JournalEntryDetail::create([
            'journal_entry_id' => $reversalJournal->id,
            'chart_of_account_id' => $detail->chart_of_account_id,
            'debit_amount' => $detail->credit_amount, // Swap
            'credit_amount' => $detail->debit_amount, // Swap
            'description' => "Pembalikan: " . ($detail->description ?? ''),
            'order' => $index,
          ]);
        }

        Log::info("Reversal journal created for saving transaction #{$transaction->id}: {$reversalJournal->journal_number}");

        return $reversalJournal;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create reversal journal for saving transaction #{$transaction->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Get debit account code based on payment method type
   */
  private static function getDebitAccountCode(string $paymentMethodType): string
  {
    // Untuk sementara semua payment method menggunakan Kas (111)
    // TODO: Buat account code khusus untuk Bank jika diperlukan
    return '111'; // Kas - semua payment method masuk ke Kas
  }

  /**
   * Get credit account code for saving transaction
   */
  private static function getCreditAccountCodeForSaving(string $transactionType): string
  {
    return match ($transactionType) {
      'pokok' => '311', // Simpanan Pokok
      'wajib' => '312', // Simpanan Wajib
      'sukarela' => '211', // Simpanan Sukarela
      'penarikan' => '211', // Penarikan dari Simpanan Sukarela
      default => '211', // Default to Simpanan Sukarela
    };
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
   * 
   * @param Loan $loan
   * @return JournalEntry|null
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
      // Debit: Piutang Usaha (112) - piutang kepada anggota
      // Credit: Kas (111) - uang yang dikeluarkan
      $debitAccountCode = '112'; // Piutang Usaha
      $creditAccountCode = '111'; // Kas

      Log::info("AutoJournalService: Account codes - Debit: {$debitAccountCode}, Credit: {$creditAccountCode}");

      $debitAccount = ChartOfAccount::where('code', $debitAccountCode)->first();
      $creditAccount = ChartOfAccount::where('code', $creditAccountCode)->first();

      if (!$debitAccount) {
        Log::error("AutoJournalService: Debit account not found for loan #{$loan->id}. Account code: {$debitAccountCode}");
        return null;
      }

      if (!$creditAccount) {
        Log::error("AutoJournalService: Credit account not found for loan #{$loan->id}. Account code: {$creditAccountCode}");
        return null;
      }

      Log::info("AutoJournalService: Found accounts for loan #{$loan->id}. Debit: {$debitAccount->code} ({$debitAccount->name}), Credit: {$creditAccount->code} ({$creditAccount->name})");

      // Create journal entry
      return DB::transaction(function () use ($loan, $debitAccount, $creditAccount) {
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
        JournalEntryDetail::create([
          'journal_entry_id' => $journalEntry->id,
          'chart_of_account_id' => $debitAccount->id,
          'debit_amount' => $loan->amount,
          'credit_amount' => 0,
          'description' => "Piutang Pinjaman - {$loan->loan_number}",
          'order' => 0,
        ]);

        JournalEntryDetail::create([
          'journal_entry_id' => $journalEntry->id,
          'chart_of_account_id' => $creditAccount->id,
          'debit_amount' => 0,
          'credit_amount' => $loan->amount,
          'description' => "Pencairan Pinjaman - {$loan->loan_number}",
          'order' => 1,
        ]);

        Log::info("Auto journal created for loan #{$loan->id}: {$journalEntry->journal_number}");

        return $journalEntry;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create auto journal for loan #{$loan->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create reversal journal entry for loan
   * 
   * @param Loan $loan
   * @return JournalEntry|null
   */
  public static function reverseFromLoan(Loan $loan): ?JournalEntry
  {
    try {
      // Find original journal entry
      $originalJournal = JournalEntry::where('reference_type', Loan::class)
        ->where('reference_id', $loan->id)
        ->first();

      if (!$originalJournal) {
        Log::info("No journal entry found to reverse for loan #{$loan->id}");
        return null;
      }

      // Check if reversal already exists (check by notes containing "Pembalikan")
      $existingReversal = JournalEntry::where('reference_type', Loan::class)
        ->where('reference_id', $loan->id)
        ->where('notes', 'LIKE', '%Pembalikan%')
        ->first();

      if ($existingReversal) {
        Log::info("Reversal journal already exists for loan #{$loan->id}");
        return $existingReversal;
      }

      // Load original journal details
      $originalDetails = $originalJournal->details;

      // Create reversal journal entry
      return DB::transaction(function () use ($loan, $originalJournal, $originalDetails) {
        $reversalJournal = JournalEntry::create([
          'cooperative_id' => $loan->cooperative_id,
          'journal_date' => now()->toDateString(),
          'description' => "Pembalikan: " . $originalJournal->description,
          'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
          'reference_type' => Loan::class,
          'reference_id' => $loan->id,
          'status' => 'draft',
          'notes' => "Pembalikan jurnal otomatis dari pinjaman #{$loan->loan_number}",
        ]);

        // Reverse all details (swap debit and credit)
        foreach ($originalDetails as $index => $detail) {
          JournalEntryDetail::create([
            'journal_entry_id' => $reversalJournal->id,
            'chart_of_account_id' => $detail->chart_of_account_id,
            'debit_amount' => $detail->credit_amount, // Swap
            'credit_amount' => $detail->debit_amount, // Swap
            'description' => "Pembalikan: " . ($detail->description ?? ''),
            'order' => $index,
          ]);
        }

        Log::info("Reversal journal created for loan #{$loan->id}: {$reversalJournal->journal_number}");

        return $reversalJournal;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create reversal journal for loan #{$loan->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create journal entry from loan payment
   * 
   * @param LoanPayment $loanPayment
   * @return JournalEntry|null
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
      // Debit: Kas (111) - uang yang diterima
      // Credit: Piutang Usaha (112) - untuk principal_payment
      // Credit: Pendapatan Jasa USP (414) - untuk interest_payment
      // Credit: Pendapatan Lain-lain (611) - untuk late_fee_payment (jika ada)
      $debitAccountCode = '111'; // Kas
      $piutangAccountCode = '112'; // Piutang Usaha
      $bungaAccountCode = '414'; // Pendapatan Jasa USP
      $dendaAccountCode = '611'; // Pendapatan Lain-lain

      $debitAccount = ChartOfAccount::where('code', $debitAccountCode)->first();
      $piutangAccount = ChartOfAccount::where('code', $piutangAccountCode)->first();
      $bungaAccount = ChartOfAccount::where('code', $bungaAccountCode)->first();
      $dendaAccount = ChartOfAccount::where('code', $dendaAccountCode)->first();

      if (!$debitAccount || !$piutangAccount || !$bungaAccount || !$dendaAccount) {
        Log::error("AutoJournalService: One or more accounts not found for loan payment #{$loanPayment->id}");
        return null;
      }

      Log::info("AutoJournalService: Found accounts for loan payment #{$loanPayment->id}");

      // Create journal entry
      return DB::transaction(function () use ($loanPayment, $debitAccount, $piutangAccount, $bungaAccount, $dendaAccount) {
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
          'description' => "Penerimaan Pembayaran Angsuran",
          'order' => $order++,
        ]);

        // Credit: Piutang Usaha (principal payment)
        if ($loanPayment->principal_payment > 0) {
          JournalEntryDetail::create([
            'journal_entry_id' => $journalEntry->id,
            'chart_of_account_id' => $piutangAccount->id,
            'debit_amount' => 0,
            'credit_amount' => $loanPayment->principal_payment,
            'description' => "Pengurangan Piutang (Pokok)",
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
            'description' => "Pendapatan Bunga Pinjaman",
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
            'description' => "Pendapatan Denda Keterlambatan",
            'order' => $order++,
          ]);
        }

        Log::info("Auto journal created for loan payment #{$loanPayment->id}: {$journalEntry->journal_number}");

        return $journalEntry;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create auto journal for loan payment #{$loanPayment->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create reversal journal entry for loan payment
   * 
   * @param LoanPayment $loanPayment
   * @return JournalEntry|null
   */
  public static function reverseFromLoanPayment(LoanPayment $loanPayment): ?JournalEntry
  {
    try {
      // Find original journal entry
      $originalJournal = JournalEntry::where('reference_type', LoanPayment::class)
        ->where('reference_id', $loanPayment->id)
        ->first();

      if (!$originalJournal) {
        Log::info("No journal entry found to reverse for loan payment #{$loanPayment->id}");
        return null;
      }

      // Check if reversal already exists (check by notes containing "Pembalikan")
      $existingReversal = JournalEntry::where('reference_type', LoanPayment::class)
        ->where('reference_id', $loanPayment->id)
        ->where('notes', 'LIKE', '%Pembalikan%')
        ->first();

      if ($existingReversal) {
        Log::info("Reversal journal already exists for loan payment #{$loanPayment->id}");
        return $existingReversal;
      }

      // Load original journal details
      $originalDetails = $originalJournal->details;

      // Create reversal journal entry
      return DB::transaction(function () use ($loanPayment, $originalJournal, $originalDetails) {
        $reversalJournal = JournalEntry::create([
          'cooperative_id' => $loanPayment->cooperative_id,
          'journal_date' => now()->toDateString(),
          'description' => "Pembalikan: " . $originalJournal->description,
          'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
          'reference_type' => LoanPayment::class,
          'reference_id' => $loanPayment->id,
          'status' => 'draft',
          'notes' => "Pembalikan jurnal otomatis dari pembayaran angsuran #{$loanPayment->reference_number}",
        ]);

        // Reverse all details (swap debit and credit)
        foreach ($originalDetails as $index => $detail) {
          JournalEntryDetail::create([
            'journal_entry_id' => $reversalJournal->id,
            'chart_of_account_id' => $detail->chart_of_account_id,
            'debit_amount' => $detail->credit_amount, // Swap
            'credit_amount' => $detail->debit_amount, // Swap
            'description' => "Pembalikan: " . ($detail->description ?? ''),
            'order' => $index,
          ]);
        }

        Log::info("Reversal journal created for loan payment #{$loanPayment->id}: {$reversalJournal->journal_number}");

        return $reversalJournal;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create reversal journal for loan payment #{$loanPayment->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create journal entry from POS transaction
   * 
   * @param PosTransaction $posTransaction
   * @return JournalEntry|null
   */
  public static function createFromPosTransaction(PosTransaction $posTransaction): ?JournalEntry
  {
    try {
      Log::info("AutoJournalService: Starting journal creation for POS transaction #{$posTransaction->id}");

      // Check if journal already exists for this transaction
      $existingJournal = JournalEntry::where('reference_type', PosTransaction::class)
        ->where('reference_id', $posTransaction->id)
        ->first();

      if ($existingJournal) {
        Log::info("AutoJournalService: Journal entry already exists for POS transaction #{$posTransaction->id}: {$existingJournal->journal_number}");
        return $existingJournal;
      }

      // Load relationships - refresh to ensure details are loaded
      $posTransaction->refresh();
      $posTransaction->load(['store', 'paymentMethod', 'details.product']);

      Log::info("AutoJournalService: Loaded relationships for POS transaction #{$posTransaction->id}");
      Log::info("AutoJournalService: Details count: " . $posTransaction->details->count());

      // Debug: log each detail
      foreach ($posTransaction->details as $detail) {
        Log::info("AutoJournalService: Detail #{$detail->id} - cost_price: " . ($detail->cost_price ?? 'null') . ", quantity: " . ($detail->quantity ?? 'null'));
      }

      // Get account codes based on store type
      $storeType = strtolower((string) ($posTransaction->store?->store_type ?? 'gerai_sembako'));
      $accountCodes = self::getAccountCodesForStoreType($storeType);

      $kasAccount = ChartOfAccount::where('code', '111')->first(); // Kas
      $penjualanAccount = ChartOfAccount::where('code', $accountCodes['penjualan'])->first();
      $hppAccount = ChartOfAccount::where('code', $accountCodes['hpp'])->first();
      $persediaanAccount = ChartOfAccount::where('code', $accountCodes['persediaan'])->first();

      if (!$kasAccount || !$penjualanAccount || !$hppAccount || !$persediaanAccount) {
        Log::error("AutoJournalService: One or more accounts not found for POS transaction #{$posTransaction->id}. Store type: {$storeType}");
        return null;
      }

      // Calculate total cost (HPP) from details
      // If cost_price is null or 0, try to get from product's purchase_price
      $totalCost = $posTransaction->details->sum(function ($detail) {
        $costPrice = $detail->cost_price ?? 0;

        // If cost_price is 0 or null, try to get from product
        if ($costPrice <= 0 && $detail->product) {
          $costPrice = $detail->product->purchase_price ?? 0;
        }

        $quantity = $detail->quantity ?? 0;
        $total = $costPrice * $quantity;

        Log::info("AutoJournalService: Detail #{$detail->id} - cost_price: {$detail->cost_price}, product purchase_price: " . ($detail->product->purchase_price ?? 'null') . ", quantity: {$quantity}, total: {$total}");

        return $total;
      });

      Log::info("AutoJournalService: Found accounts for POS transaction #{$posTransaction->id}. Total amount: {$posTransaction->total_amount}, Total cost: {$totalCost}");

      // Create journal entry
      return DB::transaction(function () use ($posTransaction, $kasAccount, $penjualanAccount, $hppAccount, $persediaanAccount, $totalCost) {
        $storeName = $posTransaction->store?->name ?? 'Toko';
        $amount = number_format($posTransaction->total_amount, 0, ',', '.');

        $journalEntry = JournalEntry::create([
          'cooperative_id' => $posTransaction->cooperative_id,
          'journal_date' => $posTransaction->transaction_date ?? now()->toDateString(),
          'description' => "Penjualan POS - {$storeName} - Rp {$amount}",
          'journal_type' => 'auto',
          'reference_type' => PosTransaction::class,
          'reference_id' => $posTransaction->id,
          'status' => 'draft',
          'notes' => "Jurnal otomatis dari transaksi POS #{$posTransaction->transaction_number}",
        ]);

        $order = 0;

        // Jurnal Penjualan: Debit Kas, Credit Penjualan
        JournalEntryDetail::create([
          'journal_entry_id' => $journalEntry->id,
          'chart_of_account_id' => $kasAccount->id,
          'debit_amount' => $posTransaction->total_amount,
          'credit_amount' => 0,
          'description' => "Penerimaan Penjualan POS",
          'order' => $order++,
        ]);

        JournalEntryDetail::create([
          'journal_entry_id' => $journalEntry->id,
          'chart_of_account_id' => $penjualanAccount->id,
          'debit_amount' => 0,
          'credit_amount' => $posTransaction->total_amount,
          'description' => "Penjualan POS",
          'order' => $order++,
        ]);

        // Jurnal HPP: Debit HPP, Credit Persediaan (hanya jika ada cost)
        Log::info("AutoJournalService: Checking if totalCost > 0. totalCost = {$totalCost}");
        if ($totalCost > 0) {
          Log::info("AutoJournalService: Creating HPP journal entries. HPP Account: {$hppAccount->code}, Persediaan Account: {$persediaanAccount->code}, Amount: {$totalCost}");

          JournalEntryDetail::create([
            'journal_entry_id' => $journalEntry->id,
            'chart_of_account_id' => $hppAccount->id,
            'debit_amount' => $totalCost,
            'credit_amount' => 0,
            'description' => "Harga Pokok Penjualan",
            'order' => $order++,
          ]);

          JournalEntryDetail::create([
            'journal_entry_id' => $journalEntry->id,
            'chart_of_account_id' => $persediaanAccount->id,
            'debit_amount' => 0,
            'credit_amount' => $totalCost,
            'description' => "Pengurangan Persediaan",
            'order' => $order++,
          ]);
        } else {
          Log::warning("AutoJournalService: totalCost is 0 or less, skipping HPP journal creation for POS transaction #{$posTransaction->id}");
        }

        Log::info("Auto journal created for POS transaction #{$posTransaction->id}: {$journalEntry->journal_number}");

        return $journalEntry;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create auto journal for POS transaction #{$posTransaction->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create reversal journal entry for POS transaction
   * 
   * @param PosTransaction $posTransaction
   * @return JournalEntry|null
   */
  public static function reverseFromPosTransaction(PosTransaction $posTransaction): ?JournalEntry
  {
    try {
      // Find original journal entry
      $originalJournal = JournalEntry::where('reference_type', PosTransaction::class)
        ->where('reference_id', $posTransaction->id)
        ->first();

      if (!$originalJournal) {
        Log::info("No journal entry found to reverse for POS transaction #{$posTransaction->id}");
        return null;
      }

      // Check if reversal already exists (check by notes containing "Pembalikan")
      $existingReversal = JournalEntry::where('reference_type', PosTransaction::class)
        ->where('reference_id', $posTransaction->id)
        ->where('notes', 'LIKE', '%Pembalikan%')
        ->first();

      if ($existingReversal) {
        Log::info("Reversal journal already exists for POS transaction #{$posTransaction->id}");
        return $existingReversal;
      }

      // Load original journal details
      $originalDetails = $originalJournal->details;

      // Create reversal journal entry
      return DB::transaction(function () use ($posTransaction, $originalJournal, $originalDetails) {
        $reversalJournal = JournalEntry::create([
          'cooperative_id' => $posTransaction->cooperative_id,
          'journal_date' => now()->toDateString(),
          'description' => "Pembalikan: " . $originalJournal->description,
          'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
          'reference_type' => PosTransaction::class,
          'reference_id' => $posTransaction->id,
          'status' => 'draft',
          'notes' => "Pembalikan jurnal otomatis dari transaksi POS #{$posTransaction->transaction_number}",
        ]);

        // Reverse all details (swap debit and credit)
        foreach ($originalDetails as $index => $detail) {
          JournalEntryDetail::create([
            'journal_entry_id' => $reversalJournal->id,
            'chart_of_account_id' => $detail->chart_of_account_id,
            'debit_amount' => $detail->credit_amount, // Swap
            'credit_amount' => $detail->debit_amount, // Swap
            'description' => "Pembalikan: " . ($detail->description ?? ''),
            'order' => $index,
          ]);
        }

        Log::info("Reversal journal created for POS transaction #{$posTransaction->id}: {$reversalJournal->journal_number}");

        return $reversalJournal;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create reversal journal for POS transaction #{$posTransaction->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Get account codes based on store type
   * 
   * @param string $storeType
   * @return array
   */
  private static function getAccountCodesForStoreType(string $storeType): array
  {
    return match (strtolower($storeType)) {
      'gerai_sembako', 'sembako' => [
        'penjualan' => '411', // Penjualan Barang Dagangan Gerai Sembako
        'hpp' => '511', // Harga Pokok Penjualan Gerai Sembako
        'persediaan' => '113', // Persediaan Barang Dagang Gerai Sembako
      ],
      'apotek' => [
        'penjualan' => '412', // Penjualan Obat Apotek
        'hpp' => '512', // Harga Pokok Penjualan Obat Apotek
        'persediaan' => '114', // Persediaan Obat Apotek
      ],
      'logistik', 'hasil_pertanian' => [
        'penjualan' => '413', // Penjualan Hasil Pertanian Logistik
        'hpp' => '513', // Harga Pokok Penjualan Hasil Pertanian Logistik
        'persediaan' => '115', // Persediaan Hasil Pertanian Logistik
      ],
      default => [
        'penjualan' => '411', // Default to Gerai Sembako
        'hpp' => '511',
        'persediaan' => '113',
      ],
    };
  }

  /**
   * Create journal entry from inventory transaction
   * 
   * @param Inventory $inventory
   * @return JournalEntry|null
   */
  public static function createFromInventory(Inventory $inventory, bool $forceCreate = false): ?JournalEntry
  {
    try {
      Log::info("AutoJournalService: Starting journal creation for inventory #{$inventory->id}");

      // Check if journal already exists for this inventory (exclude reversal journals)
      if (!$forceCreate) {
        $existingJournal = JournalEntry::where('reference_type', Inventory::class)
          ->where('reference_id', $inventory->id)
          ->where('notes', 'NOT LIKE', '%Pembalikan%') // Exclude reversal journals
          ->first();

        if ($existingJournal) {
          Log::info("AutoJournalService: Journal entry already exists for inventory #{$inventory->id}: {$existingJournal->journal_number}");
          return $existingJournal;
        }
      }

      // Skip adjustment type (usually no financial impact, or handled separately)
      if ($inventory->type === 'adjustment') {
        Log::info("AutoJournalService: Skipping journal creation for adjustment inventory #{$inventory->id}");
        return null;
      }

      // Load relationships
      $inventory->load(['store', 'inventoryItems.product']);
      Log::info("AutoJournalService: Loaded relationships for inventory #{$inventory->id}");

      // Get account codes based on store type
      $storeType = strtolower((string) ($inventory->store?->store_type ?? 'gerai_sembako'));
      $accountCodes = self::getAccountCodesForStoreType($storeType);

      $persediaanAccount = ChartOfAccount::where('code', $accountCodes['persediaan'])->first();
      $kasAccount = ChartOfAccount::where('code', '111')->first(); // Kas
      $bebanAccount = ChartOfAccount::where('code', '711')->first(); // Beban Lain-lain

      if (!$persediaanAccount || !$kasAccount || !$bebanAccount) {
        Log::error("AutoJournalService: One or more accounts not found for inventory #{$inventory->id}");
        return null;
      }

      // Calculate total from items if total is 0
      $total = $inventory->total;
      if ($total == 0) {
        $total = $inventory->inventoryItems->sum(function ($item) {
          return ($item->cost_price ?? 0) * ($item->quantity ?? 0);
        });
      }

      if ($total == 0) {
        Log::info("AutoJournalService: Total is 0 for inventory #{$inventory->id}, skipping journal creation");
        return null;
      }

      Log::info("AutoJournalService: Found accounts for inventory #{$inventory->id}. Type: {$inventory->type}, Total: {$total}");

      // Create journal entry
      return DB::transaction(function () use ($inventory, $persediaanAccount, $kasAccount, $bebanAccount, $total, $storeType) {
        $storeName = $inventory->store?->name ?? 'Toko';
        $typeLabel = $inventory->type_label;
        $sourceLabel = $inventory->source_label;
        $amount = number_format($total, 0, ',', '.');

        $journalEntry = JournalEntry::create([
          'cooperative_id' => $inventory->cooperative_id,
          'journal_date' => $inventory->created_at?->toDateString() ?? now()->toDateString(),
          'description' => "Transaksi Inventory - {$typeLabel} ({$sourceLabel}) - {$storeName} - Rp {$amount}",
          'journal_type' => 'auto',
          'reference_type' => Inventory::class,
          'reference_id' => $inventory->id,
          'status' => 'draft',
          'notes' => "Jurnal otomatis dari transaksi inventory #{$inventory->reference_number}",
        ]);

        if ($inventory->type === 'in') {
          // Stock In: Debit Persediaan, Credit Kas (default, karena tidak ada info pembayaran)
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
            'chart_of_account_id' => $kasAccount->id,
            'debit_amount' => 0,
            'credit_amount' => $total,
            'description' => "Pembayaran Pembelian Persediaan",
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
      Log::error("Failed to create auto journal for inventory #{$inventory->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create reversal journal entry for inventory
   * 
   * @param Inventory $inventory
   * @return JournalEntry|null
   */
  public static function reverseFromInventory(Inventory $inventory, ?JournalEntry $originalJournal = null): ?JournalEntry
  {
    try {
      // Find original journal entry if not provided
      if (!$originalJournal) {
        $originalJournal = JournalEntry::where('reference_type', Inventory::class)
          ->where('reference_id', $inventory->id)
          ->where('notes', 'NOT LIKE', '%Pembalikan%') // Exclude reversal journals
          ->first();
      }

      if (!$originalJournal) {
        Log::info("No journal entry found to reverse for inventory #{$inventory->id}");
        return null;
      }

      // Check if reversal already exists for this specific original journal
      $existingReversal = JournalEntry::where('reference_type', Inventory::class)
        ->where('reference_id', $inventory->id)
        ->where('notes', 'LIKE', "%Reversal dari jurnal #{$originalJournal->journal_number}%")
        ->first();

      if ($existingReversal) {
        Log::info("Reversal journal already exists for inventory #{$inventory->id}");
        return $existingReversal;
      }

      // Load original journal details
      $originalDetails = $originalJournal->details;

      // Create reversal journal entry
      return DB::transaction(function () use ($inventory, $originalJournal, $originalDetails) {
        $reversalJournal = JournalEntry::create([
          'cooperative_id' => $inventory->cooperative_id,
          'journal_date' => now()->toDateString(),
          'description' => "Pembalikan: " . $originalJournal->description,
          'journal_type' => 'auto', // Enum: 'general', 'auto', 'adjusting', 'closing'
          'reference_type' => Inventory::class,
          'reference_id' => $inventory->id,
          'status' => 'draft',
          'notes' => "Pembalikan jurnal otomatis dari transaksi inventory #{$inventory->reference_number}. Reversal dari jurnal #{$originalJournal->journal_number}",
        ]);

        // Reverse all details (swap debit and credit)
        foreach ($originalDetails as $index => $detail) {
          JournalEntryDetail::create([
            'journal_entry_id' => $reversalJournal->id,
            'chart_of_account_id' => $detail->chart_of_account_id,
            'debit_amount' => $detail->credit_amount, // Swap
            'credit_amount' => $detail->debit_amount, // Swap
            'description' => "Pembalikan: " . ($detail->description ?? ''),
            'order' => $index,
          ]);
        }

        Log::info("Reversal journal created for inventory #{$inventory->id}: {$reversalJournal->journal_number}");

        return $reversalJournal;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create reversal journal for inventory #{$inventory->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create journal entry from Order (Marketplace)
   * 
   * @param Order $order
   * @return JournalEntry|null
   */
  public static function createFromOrder(Order $order): ?JournalEntry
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
      Log::info("AutoJournalService: Order details count: " . $order->orderDetails->count());

      if ($order->orderDetails->count() === 0) {
        Log::warning("AutoJournalService: No order details found for order #{$order->id}");
        return null;
      }

      // Get payment method type to determine debit account
      $paymentMethodType = $order->paymentMethod?->type ?? 'cash';
      $debitAccountCode = match (strtolower($paymentMethodType)) {
        'bank', 'transfer', 'e_wallet' => '112', // Bank
        default => '111', // Kas
      };

      $kasAccount = ChartOfAccount::where('code', $debitAccountCode)->first();

      // Get store type from first order detail (assuming all items from same store type)
      // If multiple stores, we'll use the first one's store type
      $firstDetail = $order->orderDetails->first();
      $storeType = strtolower((string) ($firstDetail->store?->store_type ?? 'gerai_sembako'));
      $accountCodes = self::getAccountCodesForStoreType($storeType);

      $penjualanAccount = ChartOfAccount::where('code', $accountCodes['penjualan'])->first();
      $hppAccount = ChartOfAccount::where('code', $accountCodes['hpp'])->first();
      $persediaanAccount = ChartOfAccount::where('code', $accountCodes['persediaan'])->first();

      if (!$kasAccount || !$penjualanAccount || !$hppAccount || !$persediaanAccount) {
        Log::error("AutoJournalService: One or more accounts not found for order #{$order->id}. Store type: {$storeType}, Payment method: {$paymentMethodType}");
        return null;
      }

      // Calculate total cost (HPP) from order details
      // Get cost_price from product->purchase_price
      $totalCost = $order->orderDetails->sum(function ($detail) {
        $costPrice = $detail->product->purchase_price ?? 0;
        $quantity = $detail->quantity ?? 0;
        $total = $costPrice * $quantity;

        Log::info("AutoJournalService: OrderDetail #{$detail->id} - product purchase_price: " . ($detail->product->purchase_price ?? 'null') . ", quantity: {$quantity}, total: {$total}");

        return $total;
      });

      Log::info("AutoJournalService: Found accounts for order #{$order->id}. Total amount: {$order->total_amount}, Total cost: {$totalCost}");

      // Create journal entry
      return DB::transaction(function () use ($order, $kasAccount, $penjualanAccount, $hppAccount, $persediaanAccount, $totalCost) {
        $amount = number_format($order->total_amount, 0, ',', '.');

        $journalEntry = JournalEntry::create([
          'cooperative_id' => $order->cooperative_id,
          'journal_date' => $order->order_date ?? now()->toDateString(),
          'description' => "Penjualan Order - {$order->order_number} - Rp {$amount}",
          'journal_type' => 'auto',
          'reference_type' => Order::class,
          'reference_id' => $order->id,
          'status' => 'draft',
          'notes' => "Jurnal otomatis dari order marketplace #{$order->order_number}",
        ]);

        $orderIndex = 0;

        // Jurnal Penjualan: Debit Kas/Bank, Credit Penjualan
        JournalEntryDetail::create([
          'journal_entry_id' => $journalEntry->id,
          'chart_of_account_id' => $kasAccount->id,
          'debit_amount' => $order->total_amount,
          'credit_amount' => 0,
          'description' => "Penerimaan Penjualan Marketplace",
          'order' => $orderIndex++,
        ]);

        JournalEntryDetail::create([
          'journal_entry_id' => $journalEntry->id,
          'chart_of_account_id' => $penjualanAccount->id,
          'debit_amount' => 0,
          'credit_amount' => $order->total_amount,
          'description' => "Penjualan Marketplace",
          'order' => $orderIndex++,
        ]);

        // Jurnal HPP: Debit HPP, Credit Persediaan (hanya jika ada cost)
        Log::info("AutoJournalService: Checking if totalCost > 0. totalCost = {$totalCost}");
        if ($totalCost > 0) {
          Log::info("AutoJournalService: Creating HPP journal entries. HPP Account: {$hppAccount->code}, Persediaan Account: {$persediaanAccount->code}, Amount: {$totalCost}");

          JournalEntryDetail::create([
            'journal_entry_id' => $journalEntry->id,
            'chart_of_account_id' => $hppAccount->id,
            'debit_amount' => $totalCost,
            'credit_amount' => 0,
            'description' => "Harga Pokok Penjualan",
            'order' => $orderIndex++,
          ]);

          JournalEntryDetail::create([
            'journal_entry_id' => $journalEntry->id,
            'chart_of_account_id' => $persediaanAccount->id,
            'debit_amount' => 0,
            'credit_amount' => $totalCost,
            'description' => "Pengurangan Persediaan",
            'order' => $orderIndex++,
          ]);
        } else {
          Log::warning("AutoJournalService: totalCost is 0 or less, skipping HPP journal creation for order #{$order->id}");
        }

        Log::info("Auto journal created for order #{$order->id}: {$journalEntry->journal_number}");

        return $journalEntry;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create auto journal for order #{$order->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create reversal journal entry for Order
   * 
   * @param Order $order
   * @return JournalEntry|null
   */
  public static function reverseFromOrder(Order $order): ?JournalEntry
  {
    try {
      // Find original journal entry
      $originalJournal = JournalEntry::where('reference_type', Order::class)
        ->where('reference_id', $order->id)
        ->where('notes', 'NOT LIKE', '%Pembalikan%') // Exclude reversal journals
        ->first();

      if (!$originalJournal) {
        Log::info("No journal entry found to reverse for order #{$order->id}");
        return null;
      }

      // Check if reversal already exists
      $existingReversal = JournalEntry::where('reference_type', Order::class)
        ->where('reference_id', $order->id)
        ->where('notes', 'LIKE', '%Pembalikan%')
        ->first();

      if ($existingReversal) {
        Log::info("Reversal journal already exists for order #{$order->id}");
        return $existingReversal;
      }

      // Load original journal details
      $originalDetails = $originalJournal->details;

      // Create reversal journal entry
      return DB::transaction(function () use ($order, $originalJournal, $originalDetails) {
        $reversalJournal = JournalEntry::create([
          'cooperative_id' => $order->cooperative_id,
          'journal_date' => now()->toDateString(),
          'description' => "Pembalikan: " . $originalJournal->description,
          'journal_type' => 'auto',
          'reference_type' => Order::class,
          'reference_id' => $order->id,
          'status' => 'draft',
          'notes' => "Pembalikan jurnal otomatis dari order #{$order->order_number}. Reversal dari jurnal #{$originalJournal->journal_number}",
        ]);

        // Reverse all details (swap debit and credit)
        foreach ($originalDetails as $index => $detail) {
          JournalEntryDetail::create([
            'journal_entry_id' => $reversalJournal->id,
            'chart_of_account_id' => $detail->chart_of_account_id,
            'debit_amount' => $detail->credit_amount, // Swap
            'credit_amount' => $detail->debit_amount, // Swap
            'description' => "Pembalikan: " . ($detail->description ?? ''),
            'order' => $index,
          ]);
        }

        Log::info("Reversal journal created for order #{$order->id}: {$reversalJournal->journal_number}");

        return $reversalJournal;
      });
    } catch (\Exception $e) {
      Log::error("Failed to create reversal journal for order #{$order->id}: " . $e->getMessage());
      return null;
    }
  }
}
