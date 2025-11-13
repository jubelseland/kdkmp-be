<?php

namespace App\Helpers;

use App\Models\Courier;

class CourierCodeGenerator
{
  public static function generate(int $cooperativeId): string
  {
    $year = now()->format('y'); // 2 digit year (e.g., 25 for 2025)
    $month = now()->format('m'); // 2 digit month (01-12)
    $yearMonth = $year . $month; // YYMM format

    // Get the last courier for this cooperative in current month to determine next sequence
    $lastCourier = Courier::where('cooperative_id', $cooperativeId)
      ->withTrashed()
      ->where('code', 'LIKE', $yearMonth . '%')
      ->orderBy('id', 'desc')
      ->first();

    // Extract sequence from last code if exists, otherwise start from 1
    $sequence = 1;
    if ($lastCourier && $lastCourier->code) {
      $lastCode = $lastCourier->code;
      // Validate format: should be 10 digits and start with current year-month
      if (strlen($lastCode) === 10 && is_numeric($lastCode) && str_starts_with($lastCode, $yearMonth)) {
        // Extract last 6 digits as sequence
        $lastSequence = (int) substr($lastCode, 4, 6);
        $sequence = $lastSequence + 1;
      }
    }

    // Validate sequence doesn't exceed 6 digits (max 999,999)
    if ($sequence > 999999) {
      throw new \OverflowException('Sequence number exceeds maximum value (999,999) for cooperative ID: ' . $cooperativeId . ' in month ' . $yearMonth);
    }

    // Ensure uniqueness with a safety loop
    $attempts = 0;
    do {
      // Format: 2 digit year + 2 digit month + 6 digit sequence = 10 digits total
      $seqPart = str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
      $candidate = $yearMonth . $seqPart;

      $exists = Courier::where('cooperative_id', $cooperativeId)
        ->where('code', $candidate)
        ->withTrashed()
        ->exists();

      if (!$exists) {
        return $candidate;
      }

      $sequence++;
      $attempts++;
    } while ($attempts < 20);

    // If we still have collisions after 20 attempts, throw exception
    throw new \RuntimeException('Unable to generate unique courier code after multiple attempts for cooperative ID: ' . $cooperativeId . ' in month ' . $yearMonth);
  }
}
