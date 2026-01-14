<?php

namespace App\Helpers;

use App\Models\PosTransaction;
use App\Models\Inventory;
use App\Models\Member;
use App\Models\Order;
use App\Models\ProgramAccount;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use Illuminate\Support\Str;

class NumberGenerator
{
  public static function generateTransactionNumber(int $storeId): string
  {
    $date = date('Ymd');
    $storeCode = str_pad((string)$storeId, 2, '0', STR_PAD_LEFT);
    $prefix = "TRX-ST{$storeCode}-{$date}-";

    // Get last transaction for today in this store
    $lastTransaction = PosTransaction::where('store_id', $storeId)
      ->where('transaction_number', 'LIKE', $prefix . '%')
      ->orderBy('transaction_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastTransaction && preg_match('/-(\d+)$/', $lastTransaction->transaction_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  public static function generateInventoryNumber(string $type, int $cooperativeId): string
  {
    $date = date('Ymd');
    $typeCode = strtoupper($type);
    $coopCode = str_pad((string)$cooperativeId, 3, '0', STR_PAD_LEFT);
    $prefix = "INV-{$coopCode}-{$typeCode}-{$date}-";

    $lastInventory = Inventory::where('cooperative_id', $cooperativeId)
      ->where('reference_number', 'LIKE', $prefix . '%')
      ->orderBy('reference_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastInventory && preg_match('/-(\d+)$/', $lastInventory->reference_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
  }

  public static function generateMemberNumber(int $cooperativeId): string
  {
    // Get village code from cooperative
    $cooperative = \App\Models\Cooperative::with('village')->find($cooperativeId);

    if (!$cooperative) {
      throw new \InvalidArgumentException("Cooperative dengan ID {$cooperativeId} tidak ditemukan");
    }

    if (!$cooperative->village) {
      throw new \InvalidArgumentException("Cooperative dengan ID {$cooperativeId} tidak memiliki village");
    }

    $villageCode = $cooperative->village->code;

    if (empty($villageCode)) {
      throw new \InvalidArgumentException("Village untuk cooperative {$cooperativeId} tidak memiliki code");
    }

    // Format: village_code + 4 digit sequence
    // Get last member for this village
    $lastMember = Member::whereHas('cooperative', function ($query) use ($villageCode) {
      $query->whereHas('village', function ($q) use ($villageCode) {
        $q->where('code', $villageCode);
      });
    })
      ->where('member_number', 'LIKE', $villageCode . '%')
      ->whereNotNull('member_number')
      ->orderBy('member_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastMember && preg_match('/^' . preg_quote($villageCode, '/') . '(\d{4})$/', $lastMember->member_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    // Validate maximum sequence (9999 per village)
    if ($sequence > 9999) {
      throw new \OverflowException("Maximum member number reached for village dengan code {$villageCode}");
    }

    $sequencePart = str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);

    return $villageCode . $sequencePart; // 36031020010001, 36031020010002, etc.
  }

  public static function generateTrackingNumber(int $cooperativeId): string
  {
    $prefix = 'KDM'; // Koperasi Digital Marketplace
    $date = now()->format('Ymd'); // YYYYMMDD format (e.g., 20251120)

    // Ensure uniqueness with a safety loop
    $attempts = 0;
    $maxAttempts = 50; // Increased because random can have more collisions

    do {
      // Generate random alphanumeric suffix (4 characters, uppercase)
      $suffix = strtoupper(Str::random(4));

      // Combine: prefix + date + suffix
      $candidate = $prefix . $date . $suffix;

      // Check if this tracking number already exists (global check, not per cooperative)
      $exists = Order::where('tracking_number', $candidate)
        ->withTrashed()
        ->exists();

      if (!$exists) {
        return $candidate;
      }

      $attempts++;
    } while ($attempts < $maxAttempts);

    // If we still have collisions after max attempts, throw exception
    throw new \RuntimeException('Unable to generate unique tracking number after ' . $maxAttempts . ' attempts. Date: ' . $date);
  }

  /**
   * Generate account number for program tabungan
   * Format: {PROGRAM_TYPE}-{YEAR}-{NUMBER}
   * Contoh: UMRAH-2025-001
   */
  public static function generateProgramAccountNumber(int $programPackageId): string
  {
    $package = ProgramPackage::with('programType')->find($programPackageId);

    if (!$package) {
      throw new \InvalidArgumentException("Program package dengan ID {$programPackageId} tidak ditemukan");
    }

    if (!$package->programType) {
      throw new \InvalidArgumentException("Program package dengan ID {$programPackageId} tidak memiliki program type");
    }

    $programTypeCode = strtoupper($package->programType->code);
    $currentYear = date('Y');

    $lastAccount = ProgramAccount::where('account_number', 'like', "{$programTypeCode}-{$currentYear}-%")
      ->orderBy('account_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastAccount) {
      $lastNumber = (int) substr($lastAccount->account_number, -3);
      $nextNumber = $lastNumber + 1;
    } else {
      $nextNumber = 1;
    }

    $sequenceNumber = str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

    return "{$programTypeCode}-{$currentYear}-{$sequenceNumber}";
  }

  /**
   * Generate reference number for program transaction
   * Format: TRX-PRG-{YEAR}-{NUMBER}
   * Contoh: TRX-PRG-2025-001
   */
  public static function generateProgramTransactionReferenceNumber(int $cooperativeId): string
  {
    $prefix = 'TRX-PRG';
    $currentYear = date('Y');
    $fullPrefix = "{$prefix}-{$currentYear}-";

    $lastTransaction = ProgramTransaction::where('reference_number', 'like', $fullPrefix . '%')
      ->orderBy('reference_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastTransaction && preg_match('/-(\d+)$/', $lastTransaction->reference_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    $sequenceNumber = str_pad($sequence, 4, '0', STR_PAD_LEFT);

    return "{$fullPrefix}{$sequenceNumber}";
  }

  /**
   * Generate unique resignation number
   * Format: RES-YYYYMMDD-XXXX
   * 
   * This method uses raw SQL to ensure all records (including soft deleted) are considered
   * to prevent duplicate numbers even after soft delete
   * 
   * @param int|null $cooperativeId Optional cooperative ID for scoping (not used currently but kept for consistency)
   * @return string
   */
  public static function generateResignationNumber(?int $cooperativeId = null): string
  {
    $datePart = now()->format('Ymd');
    $prefix = 'RES-' . $datePart . '-';
    $tableName = 'member_resignations';

    // Use database transaction with lock to prevent race conditions
    return \Illuminate\Support\Facades\DB::transaction(function () use ($prefix, $tableName) {
      // Use raw SQL query to ensure we get ALL records including soft deleted
      // Raw query bypasses Eloquent's soft delete scope
      $lastResignation = \Illuminate\Support\Facades\DB::selectOne(
        "SELECT resignation_number FROM {$tableName} 
         WHERE resignation_number LIKE ? 
         ORDER BY resignation_number DESC 
         LIMIT 1 
         FOR UPDATE",
        [$prefix . '%']
      );

      if ($lastResignation && preg_match('/-(\d+)$/', $lastResignation->resignation_number, $matches)) {
        $sequence = intval($matches[1]) + 1;
      } else {
        $sequence = 1;
      }

      $sequenceNumber = str_pad($sequence, 4, '0', STR_PAD_LEFT);
      $resignationNumber = $prefix . $sequenceNumber;

      // Double-check uniqueness using raw query to include ALL records (including soft deleted)
      $maxAttempts = 100; // Prevent infinite loop
      $attempts = 0;
      $exists = \Illuminate\Support\Facades\DB::selectOne(
        "SELECT id FROM {$tableName} WHERE resignation_number = ? LIMIT 1",
        [$resignationNumber]
      );

      while ($exists && $attempts < $maxAttempts) {
        $sequence++;
        $sequenceNumber = str_pad($sequence, 4, '0', STR_PAD_LEFT);
        $resignationNumber = $prefix . $sequenceNumber;
        $exists = \Illuminate\Support\Facades\DB::selectOne(
          "SELECT id FROM {$tableName} WHERE resignation_number = ? LIMIT 1",
          [$resignationNumber]
        );
        $attempts++;
      }

      if ($attempts >= $maxAttempts) {
        throw new \RuntimeException('Failed to generate unique resignation number after ' . $maxAttempts . ' attempts');
      }

      return $resignationNumber;
    });
  }
}
