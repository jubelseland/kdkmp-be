<?php

namespace App\Helpers;

use App\Models\PosTransaction;
use App\Models\Inventory;

class NumberGenerator
{
  /**
   * Generate unique POS Transaction number.
   * Format: TRX-{STORE_CODE}-{YYYYMMDD}-{SEQUENCE}
   * Example: TRX-ST01-20241110-0001
   * 
   * @param int $storeId
   * @return string
   */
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

  /**
   * Generate unique Inventory Reference number.
   * Format: INV-{TYPE}-{YYYYMMDD}-{SEQUENCE}
   * Example: INV-IN-20241110-0001
   * 
   * @param string $type (in, out, adjustment)
   * @param int $cooperativeId
   * @return string
   */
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
}
