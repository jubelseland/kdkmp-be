<?php

namespace App\Helpers;

use App\Models\PosTransaction;
use App\Models\Inventory;
use App\Models\Member;
use App\Models\Order;
use App\Models\ProgramAccount;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\MemberResignation;
use App\Models\CourierWithdrawal;
use Illuminate\Support\Str;

class NumberGeneratorMultiTenant
{
  /**
   * Generate reference number for saving transaction
   * Format: STRX-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateSavingTransactionReference(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "STRX-{$date}-";

    $lastTransaction = SavingTransaction::where('cooperative_id', $cooperativeId)
      ->where('reference_number', 'LIKE', $prefix . '%')
      ->orderBy('reference_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastTransaction && preg_match('/-(\d+)$/', $lastTransaction->reference_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  /**
   * Generate bank reference number for saving withdrawal
   * Format: WD-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateWithdrawalBankReference(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "WD-{$date}-";

    $lastWithdrawal = SavingWithdrawal::where('cooperative_id', $cooperativeId)
      ->where('bank_reference_number', 'LIKE', $prefix . '%')
      ->orderBy('bank_reference_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastWithdrawal && preg_match('/-(\d+)$/', $lastWithdrawal->bank_reference_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  /**
   * Generate loan number
   * Format: LOAN-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateLoanNumber(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "LOAN-{$date}-";

    $lastLoan = Loan::where('cooperative_id', $cooperativeId)
      ->where('loan_number', 'LIKE', $prefix . '%')
      ->orderBy('loan_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastLoan && preg_match('/-(\d+)$/', $lastLoan->loan_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  /**
   * Generate loan payment reference number
   * Format: LPAY-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateLoanPaymentReference(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "LPAY-{$date}-";

    $lastPayment = LoanPayment::where('cooperative_id', $cooperativeId)
      ->where('reference_number', 'LIKE', $prefix . '%')
      ->orderBy('reference_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastPayment && preg_match('/-(\d+)$/', $lastPayment->reference_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  /**
   * Generate order number
   * Format: ORD-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateOrderNumber(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "ORD-{$date}-";

    $lastOrder = Order::where('cooperative_id', $cooperativeId)
      ->where('order_number', 'LIKE', $prefix . '%')
      ->orderBy('order_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastOrder && preg_match('/-(\d+)$/', $lastOrder->order_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  /**
   * Generate tracking number for order delivery
   * Format: KDM{YYYYMMDD}{RANDOM}
   * Unique per cooperative (with cooperative filter)
   */
  public static function generateTrackingNumber(int $cooperativeId): string
  {
    $prefix = 'KDM';
    $date = now()->format('Ymd');

    $attempts = 0;
    $maxAttempts = 50;

    do {
      $suffix = strtoupper(Str::random(4));
      $candidate = $prefix . $date . $suffix;

      // Check per cooperative
      $exists = Order::where('cooperative_id', $cooperativeId)
        ->where('tracking_number', $candidate)
        ->withTrashed()
        ->exists();

      if (!$exists) {
        return $candidate;
      }

      $attempts++;
    } while ($attempts < $maxAttempts);

    throw new \RuntimeException('Unable to generate unique tracking number after ' . $maxAttempts . ' attempts');
  }

  /**
   * Generate resignation number
   * Format: RES-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateResignationNumber(int $cooperativeId): string
  {
    $datePart = now()->format('Ymd');
    $prefix = 'RES-' . $datePart . '-';

    return \Illuminate\Support\Facades\DB::transaction(function () use ($prefix, $cooperativeId) {
      $lastResignation = \Illuminate\Support\Facades\DB::selectOne(
        "SELECT resignation_number FROM member_resignations 
         WHERE cooperative_id = ? AND resignation_number LIKE ? 
         ORDER BY resignation_number DESC 
         LIMIT 1 
         FOR UPDATE",
        [$cooperativeId, $prefix . '%']
      );

      if ($lastResignation && preg_match('/-(\d+)$/', $lastResignation->resignation_number, $matches)) {
        $sequence = intval($matches[1]) + 1;
      } else {
        $sequence = 1;
      }

      return $prefix . str_pad($sequence, 4, '0', STR_PAD_LEFT);
    });
  }

  /**
   * Generate courier withdrawal number
   * Format: CWD-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateCourierWithdrawalNumber(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "CWD-{$date}-";

    $lastWithdrawal = CourierWithdrawal::where('cooperative_id', $cooperativeId)
      ->where('withdrawal_number', 'LIKE', $prefix . '%')
      ->orderBy('withdrawal_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastWithdrawal && preg_match('/-(\d+)$/', $lastWithdrawal->withdrawal_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  /**
   * Generate program transaction reference number
   * Format: PTRX-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateProgramTransactionReference(int $cooperativeId): string
  {
    $date = date('Ymd');
    $prefix = "PTRX-{$date}-";

    $lastTransaction = ProgramTransaction::where('cooperative_id', $cooperativeId)
      ->where('reference_number', 'LIKE', $prefix . '%')
      ->orderBy('reference_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastTransaction && preg_match('/-(\d+)$/', $lastTransaction->reference_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }
}
