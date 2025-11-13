<?php

namespace App\Helpers;

use App\Models\PosTransaction;
use App\Models\Inventory;
use App\Models\Member;
use App\Models\Order;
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
    $prefix = "INV-{$typeCode}-{$date}-";

    // Get last inventory for today with this type in this cooperative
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
    $year = date('Y'); // 2025
    $coopCode = str_pad((string)$cooperativeId, 3, '0', STR_PAD_LEFT); // 001, 010, 100
    $prefix = $year . $coopCode; // 2025001, 2025010, 2025100

    // Get last member for this cooperative in current year
    $lastMember = Member::where('cooperative_id', $cooperativeId)
      ->where('member_number', 'LIKE', $prefix . '%')
      ->whereNotNull('member_number')
      ->orderBy('member_number', 'desc')
      ->lockForUpdate()
      ->first();

    if ($lastMember && preg_match('/^' . preg_quote($prefix, '/') . '(\d{4})$/', $lastMember->member_number, $matches)) {
      $sequence = intval($matches[1]) + 1;
    } else {
      $sequence = 1;
    }

    // Validate maximum sequence (9999 per year per cooperative)
    if ($sequence > 9999) {
      throw new \OverflowException("Maximum member number reached for cooperative {$cooperativeId} in year {$year}");
    }

    $sequencePart = str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);

    return $prefix . $sequencePart; // 20250010001, 20250010002, etc.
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
}
