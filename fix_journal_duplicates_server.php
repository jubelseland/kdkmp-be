<?php

/**
 * Script untuk fix duplikat journal_entries di server production
 * 
 * Cara pakai:
 * php fix_journal_duplicates_server.php
 */

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "\n=== FIXING JOURNAL ENTRIES DUPLICATES ===\n\n";

DB::beginTransaction();

try {
  // Find duplicates
  $duplicates = DB::select("
        SELECT cooperative_id, journal_number, COUNT(*) as count, GROUP_CONCAT(id) as ids
        FROM journal_entries 
        GROUP BY cooperative_id, journal_number 
        HAVING count > 1
    ");

  if (empty($duplicates)) {
    echo "✅ No duplicates found!\n";
    DB::commit();
    exit(0);
  }

  echo "Found " . count($duplicates) . " duplicate journal_number(s)\n\n";

  $totalFixed = 0;

  foreach ($duplicates as $dup) {
    $ids = explode(',', $dup->ids);
    echo "Processing: cooperative_id={$dup->cooperative_id}, journal_number={$dup->journal_number}\n";
    echo "  Found {$dup->count} records with IDs: " . implode(', ', $ids) . "\n";

    // Keep first record, update others
    $first = true;
    foreach ($ids as $id) {
      if ($first) {
        echo "  Keeping: ID {$id}\n";
        $first = false;
        continue;
      }

      // Generate new unique journal_number
      $record = DB::table('journal_entries')->where('id', $id)->first();
      $newJournalNumber = $dup->journal_number . '-' . $id;

      // Make sure it's unique
      $attempt = 0;
      while (DB::table('journal_entries')
        ->where('cooperative_id', $dup->cooperative_id)
        ->where('journal_number', $newJournalNumber)
        ->exists() && $attempt < 100
      ) {
        $newJournalNumber = $dup->journal_number . '-' . $id . '-' . $attempt;
        $attempt++;
      }

      DB::table('journal_entries')
        ->where('id', $id)
        ->update(['journal_number' => $newJournalNumber]);

      echo "  Updated: ID {$id} → {$newJournalNumber}\n";
      $totalFixed++;
    }
    echo "\n";
  }

  echo "=== SUMMARY ===\n";
  echo "Fixed {$totalFixed} duplicate record(s)\n";
  echo "\nCommitting changes...\n";

  DB::commit();

  echo "✅ DONE!\n";
  echo "You can now run: php artisan migrate\n\n";
} catch (\Exception $e) {
  DB::rollBack();
  echo "\n❌ ERROR: " . $e->getMessage() . "\n";
  echo "Changes rolled back.\n\n";
  exit(1);
}
