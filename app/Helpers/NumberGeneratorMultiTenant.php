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
    $prefix = 'STRX' . date('Ymd');

    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = SavingTransaction::where('cooperative_id', $cooperativeId)
        ->where('reference_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique saving transaction reference.');
  }

  /**
   * Generate bank reference number for saving withdrawal
   * Format: WD-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateWithdrawalBankReference(int $cooperativeId): string
  {
    $prefix = 'WD' . date('Ymd');

    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = SavingWithdrawal::where('cooperative_id', $cooperativeId)
        ->where('bank_reference_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique withdrawal reference.');
  }

  /**
   * Generate loan number
   * Format: LOAN-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateLoanNumber(int $cooperativeId): string
  {
    $prefix = 'LOAN' . date('Ymd');

    // Attempt to generate a unique random number
    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = Loan::where('cooperative_id', $cooperativeId)
        ->where('loan_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique loan number. Please retry.');
  }

  /**
   * Generate loan payment reference number
   * Format: LPAY-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateLoanPaymentReference(int $cooperativeId): string
  {
    $prefix = 'LPAY' . date('Ymd');

    // Attempt to generate a unique random number
    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = LoanPayment::where('cooperative_id', $cooperativeId)
        ->where('reference_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique loan payment reference. Please retry.');
  }

  /**
   * Generate order number
   * Format: ORD-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateOrderNumber(int $cooperativeId): string
  {
    $prefix = 'ORD' . date('Ymd');

    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = Order::where('cooperative_id', $cooperativeId)
        ->where('order_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique order number.');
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
    $prefix = 'RES' . date('Ymd');

    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = MemberResignation::where('cooperative_id', $cooperativeId)
        ->where('resignation_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique resignation number.');
  }

  /**
   * Generate courier withdrawal number
   * Format: CWD-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateCourierWithdrawalNumber(int $cooperativeId): string
  {
    $prefix = 'CWD' . date('Ymd');

    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = CourierWithdrawal::where('cooperative_id', $cooperativeId)
        ->where('withdrawal_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique courier withdrawal number.');
  }

  /**
   * Generate program transaction reference number
   * Format: PTRX-{YYYYMMDD}-{SEQUENCE}
   * Unique per cooperative
   */
  public static function generateProgramTransactionReference(int $cooperativeId): string
  {
    $prefix = 'PTRX' . date('Ymd');

    for ($i = 0; $i < 20; $i++) {
      $random = strtoupper(\Illuminate\Support\Str::random(4));
      $number = $prefix . $random;

      $exists = ProgramTransaction::where('cooperative_id', $cooperativeId)
        ->where('reference_number', $number)
        ->exists();

      if (!$exists) {
        return $number;
      }
    }

    throw new \Exception('Failed to generate unique program transaction reference.');
  }
}
