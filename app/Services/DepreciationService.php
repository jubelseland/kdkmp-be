<?php

namespace App\Services;

use App\Models\FixedAsset;
use App\Models\DepreciationEntry;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DepreciationService
{
  /**
   * Process depreciation for a single asset for a specific month/year
   * 
   * @param FixedAsset $asset
   * @param int $month (1-12)
   * @param int $year (e.g., 2025)
   * @return DepreciationEntry|null
   */
  public static function processDepreciation(FixedAsset $asset, int $month, int $year): ?DepreciationEntry
  {
    try {
      Log::info("DepreciationService: Processing depreciation for asset #{$asset->id} ({$asset->asset_name}) for {$month}/{$year}");

      // Validate month
      if ($month < 1 || $month > 12) {
        Log::error("DepreciationService: Invalid month {$month}. Must be between 1-12.");
        return null;
      }

      // Check if asset is active and not fully depreciated
      if ($asset->status !== 'active') {
        Log::info("DepreciationService: Asset #{$asset->id} is not active (status: {$asset->status}), skipping depreciation.");
        return null;
      }

      if ($asset->isFullyDepreciated()) {
        Log::info("DepreciationService: Asset #{$asset->id} is fully depreciated, skipping depreciation.");
        return null;
      }

      // Opsi Umum: Penyusutan mulai bulan berikutnya setelah pembelian
      // Jika aset dibeli di bulan yang sama dengan periode penyusutan, skip
      $purchaseMonth = $asset->purchase_date->month;
      $purchaseYear = $asset->purchase_date->year;

      if ($purchaseMonth == $month && $purchaseYear == $year) {
        Log::info("DepreciationService: Asset #{$asset->id} was purchased in {$month}/{$year}, skipping depreciation for purchase month (penyusutan mulai bulan berikutnya).");
        return null;
      }

      // Pastikan periode penyusutan tidak lebih awal dari bulan pembelian
      $purchaseDate = Carbon::create($purchaseYear, $purchaseMonth, 1);
      $processDate = Carbon::create($year, $month, 1);

      if ($processDate->lt($purchaseDate)) {
        Log::info("DepreciationService: Asset #{$asset->id} purchase date ({$purchaseDate->format('Y-m-d')}) is after process period ({$processDate->format('Y-m-d')}), skipping.");
        return null;
      }

      // Check if depreciation already exists for this period
      $existingEntry = DepreciationEntry::where('fixed_asset_id', $asset->id)
        ->where('period_month', $month)
        ->where('period_year', $year)
        ->first();

      if ($existingEntry) {
        Log::info("DepreciationService: Depreciation entry already exists for asset #{$asset->id} for {$month}/{$year}.");
        return $existingEntry;
      }

      // Calculate depreciation amount
      $depreciationAmount = $asset->calculateMonthlyDepreciation();

      if ($depreciationAmount <= 0) {
        Log::warning("DepreciationService: Depreciation amount is 0 or negative for asset #{$asset->id}, skipping.");
        return null;
      }

      // Check if depreciation would exceed residual value
      $newBookValue = $asset->current_book_value - $depreciationAmount;
      if ($newBookValue < $asset->residual_value) {
        // Adjust depreciation to not go below residual value
        $depreciationAmount = $asset->current_book_value - $asset->residual_value;
        Log::info("DepreciationService: Adjusting depreciation amount to {$depreciationAmount} to not exceed residual value.");

        if ($depreciationAmount <= 0) {
          Log::info("DepreciationService: Adjusted depreciation amount is 0, skipping.");
          return null;
        }
      }

      // Get depreciation date (use purchase date day, but in the processed month/year)
      // Contoh: Jika aset dibeli tanggal 15 Oktober, penyusutan setiap bulan pakai tanggal 15
      $purchaseDay = $asset->purchase_date->day;

      // Coba buat tanggal dengan hari yang sama dengan tanggal perolehan
      $depreciationDate = Carbon::create($year, $month, $purchaseDay);

      // Jika tanggal tidak valid (misal: 31 di bulan yang hanya punya 30 hari),
      // Carbon akan adjust ke bulan berikutnya, jadi kita cek apakah masih di bulan yang sama
      if ($depreciationDate->month != $month || $depreciationDate->year != $year) {
        // Jika tidak valid, gunakan akhir bulan
        $depreciationDate = Carbon::create($year, $month, 1)->endOfMonth();
        Log::info("DepreciationService: Invalid date for day {$purchaseDay} in {$month}/{$year}, using end of month ({$depreciationDate->format('Y-m-d')}) instead.");
      }

      // Store before values
      $accumulatedDepreciationBefore = $asset->accumulated_depreciation;
      $bookValueBefore = $asset->current_book_value;

      // Calculate after values
      $accumulatedDepreciationAfter = $accumulatedDepreciationBefore + $depreciationAmount;
      $bookValueAfter = $bookValueBefore - $depreciationAmount;

      // Ensure book value doesn't go below residual value
      if ($bookValueAfter < $asset->residual_value) {
        $bookValueAfter = $asset->residual_value;
        $accumulatedDepreciationAfter = $asset->purchase_price - $asset->residual_value;
      }

      return DB::transaction(function () use (
        $asset,
        $month,
        $year,
        $depreciationDate,
        $depreciationAmount,
        $accumulatedDepreciationBefore,
        $accumulatedDepreciationAfter,
        $bookValueBefore,
        $bookValueAfter
      ) {
        // Create journal entry for depreciation
        $journalEntry = self::createDepreciationJournal(
          $asset,
          $depreciationDate,
          $depreciationAmount
        );

        if (!$journalEntry) {
          Log::error("DepreciationService: Failed to create journal entry for asset #{$asset->id}.");
          throw new \Exception("Failed to create journal entry for depreciation.");
        }

        // Create depreciation entry
        $depreciationEntry = DepreciationEntry::create([
          'fixed_asset_id' => $asset->id,
          'journal_entry_id' => $journalEntry->id,
          'depreciation_date' => $depreciationDate,
          'depreciation_amount' => $depreciationAmount,
          'accumulated_depreciation_before' => $accumulatedDepreciationBefore,
          'accumulated_depreciation_after' => $accumulatedDepreciationAfter,
          'book_value_before' => $bookValueBefore,
          'book_value_after' => $bookValueAfter,
          'period_month' => $month,
          'period_year' => $year,
        ]);

        // Update asset
        $asset->accumulated_depreciation = $accumulatedDepreciationAfter;
        $asset->current_book_value = $bookValueAfter;

        // Update status if fully depreciated
        if ($asset->isFullyDepreciated()) {
          $asset->status = 'fully_depreciated';
          Log::info("DepreciationService: Asset #{$asset->id} is now fully depreciated.");
        }

        $asset->save();

        Log::info("DepreciationService: Successfully processed depreciation for asset #{$asset->id} for {$month}/{$year}. Amount: {$depreciationAmount}");

        return $depreciationEntry;
      });
    } catch (\Exception $e) {
      Log::error("DepreciationService: Error processing depreciation for asset #{$asset->id} for {$month}/{$year}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create journal entry for depreciation
   * 
   * @param FixedAsset $asset
   * @param Carbon $depreciationDate
   * @param float $depreciationAmount
   * @return JournalEntry|null
   */
  protected static function createDepreciationJournal(
    FixedAsset $asset,
    Carbon $depreciationDate,
    float $depreciationAmount
  ): ?JournalEntry {
    try {
      // Load required relationships
      $asset->load(['depreciationAccount', 'accumulationAccount']);

      if (!$asset->depreciationAccount) {
        Log::error("DepreciationService: Depreciation account not found for asset #{$asset->id}.");
        return null;
      }

      if (!$asset->accumulationAccount) {
        Log::error("DepreciationService: Accumulation account not found for asset #{$asset->id}.");
        return null;
      }

      // Create journal entry
      $journalEntry = JournalEntry::create([
        'cooperative_id' => $asset->cooperative_id,
        'journal_date' => $depreciationDate->toDateString(),
        'description' => "Penyusutan Aset - {$asset->asset_name}",
        'journal_type' => 'auto',
        'reference_type' => FixedAsset::class,
        'reference_id' => $asset->id,
        'status' => 'draft', // Default draft, perlu approval
        'notes' => "Jurnal otomatis penyusutan aset tetap #{$asset->asset_code} untuk periode {$depreciationDate->format('F Y')}",
      ]);

      // Create journal details
      // Debit: Beban Penyusutan
      JournalEntryDetail::create([
        'journal_entry_id' => $journalEntry->id,
        'chart_of_account_id' => $asset->depreciationAccount->id,
        'debit_amount' => $depreciationAmount,
        'credit_amount' => 0,
        'description' => "Beban Penyusutan {$asset->asset_name}",
        'order' => 0,
      ]);

      // Credit: Akumulasi Penyusutan
      JournalEntryDetail::create([
        'journal_entry_id' => $journalEntry->id,
        'chart_of_account_id' => $asset->accumulationAccount->id,
        'debit_amount' => 0,
        'credit_amount' => $depreciationAmount,
        'description' => "Akumulasi Penyusutan {$asset->asset_name}",
        'order' => 1,
      ]);

      Log::info("DepreciationService: Created journal entry #{$journalEntry->journal_number} for depreciation of asset #{$asset->id}.");

      return $journalEntry;
    } catch (\Exception $e) {
      Log::error("DepreciationService: Error creating journal entry for asset #{$asset->id}: " . $e->getMessage());
      return null;
    }
  }

  /**
   * Process depreciation for all active assets for a specific month/year
   * 
   * @param int $month (1-12)
   * @param int $year (e.g., 2025)
   * @param int|null $cooperativeId Optional: filter by cooperative
   * @return array ['processed' => int, 'skipped' => int, 'errors' => int]
   */
  public static function processDepreciationForAllAssets(
    int $month,
    int $year,
    ?int $cooperativeId = null
  ): array {
    $result = [
      'processed' => 0,
      'skipped' => 0,
      'errors' => 0,
    ];

    try {
      Log::info("DepreciationService: Processing depreciation for all assets for {$month}/{$year}" . ($cooperativeId ? " (cooperative: {$cooperativeId})" : ""));

      $query = FixedAsset::where('status', 'active');

      if ($cooperativeId) {
        $query->where('cooperative_id', $cooperativeId);
      }

      $assets = $query->get();

      Log::info("DepreciationService: Found {$assets->count()} active assets to process.");

      foreach ($assets as $asset) {
        $depreciationEntry = self::processDepreciation($asset, $month, $year);

        if ($depreciationEntry) {
          $result['processed']++;
        } else {
          // Check if it was skipped (already exists) or error
          $existingEntry = DepreciationEntry::where('fixed_asset_id', $asset->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->first();

          if ($existingEntry) {
            $result['skipped']++;
          } else {
            $result['errors']++;
          }
        }
      }

      Log::info("DepreciationService: Completed processing. Processed: {$result['processed']}, Skipped: {$result['skipped']}, Errors: {$result['errors']}");

      return $result;
    } catch (\Exception $e) {
      Log::error("DepreciationService: Error processing depreciation for all assets: " . $e->getMessage());
      $result['errors']++;
      return $result;
    }
  }

  /**
   * Process depreciation for previous month (useful for scheduled jobs)
   * 
   * @param int|null $cooperativeId Optional: filter by cooperative
   * @return array
   */
  public static function processDepreciationForPreviousMonth(?int $cooperativeId = null): array
  {
    $previousMonth = Carbon::now()->subMonth();
    $month = $previousMonth->month;
    $year = $previousMonth->year;

    Log::info("DepreciationService: Processing depreciation for previous month: {$month}/{$year}");

    return self::processDepreciationForAllAssets($month, $year, $cooperativeId);
  }

  /**
   * Process depreciation for assets based on today's date
   * Jurnal penyusutan tercreate otomatis pada tanggal yang sama dengan tanggal perolehan setiap bulan
   * 
   * @param int|null $cooperativeId Optional: filter by cooperative
   * @return array
   */
  public static function processDepreciationForToday(?int $cooperativeId = null): array
  {
    $today = Carbon::now();
    $todayDay = $today->day;
    $todayMonth = $today->month;
    $todayYear = $today->year;

    Log::info("DepreciationService: Processing depreciation for today ({$today->format('Y-m-d')}) - checking assets with purchase day = {$todayDay}");

    $result = [
      'processed' => 0,
      'skipped' => 0,
      'errors' => 0,
    ];

    try {
      $query = FixedAsset::where('status', 'active');

      if ($cooperativeId) {
        $query->where('cooperative_id', $cooperativeId);
      }

      $assets = $query->get();

      Log::info("DepreciationService: Found {$assets->count()} active assets to check.");

      foreach ($assets as $asset) {
        // Cek apakah tanggal perolehan (day) sama dengan tanggal hari ini
        $purchaseDay = $asset->purchase_date->day;

        if ($purchaseDay != $todayDay) {
          // Skip jika tanggal perolehan tidak sama dengan tanggal hari ini
          continue;
        }

        // Pastikan bukan bulan pembelian (sesuai aturan umum)
        $purchaseMonth = $asset->purchase_date->month;
        $purchaseYear = $asset->purchase_date->year;

        if ($purchaseMonth == $todayMonth && $purchaseYear == $todayYear) {
          Log::info("DepreciationService: Asset #{$asset->id} was purchased in {$todayMonth}/{$todayYear}, skipping depreciation for purchase month.");
          continue;
        }

        // Pastikan periode penyusutan tidak lebih awal dari bulan pembelian
        $purchaseDate = Carbon::create($purchaseYear, $purchaseMonth, 1);
        $processDate = Carbon::create($todayYear, $todayMonth, 1);

        if ($processDate->lt($purchaseDate)) {
          Log::info("DepreciationService: Asset #{$asset->id} purchase date ({$purchaseDate->format('Y-m-d')}) is after process period ({$processDate->format('Y-m-d')}), skipping.");
          continue;
        }

        // Proses penyusutan untuk bulan/tahun saat ini
        $depreciationEntry = self::processDepreciation($asset, $todayMonth, $todayYear);

        if ($depreciationEntry) {
          $result['processed']++;
        } else {
          // Check if it was skipped (already exists) or error
          $existingEntry = DepreciationEntry::where('fixed_asset_id', $asset->id)
            ->where('period_month', $todayMonth)
            ->where('period_year', $todayYear)
            ->first();

          if ($existingEntry) {
            $result['skipped']++;
          } else {
            $result['errors']++;
          }
        }
      }

      Log::info("DepreciationService: Completed processing for today. Processed: {$result['processed']}, Skipped: {$result['skipped']}, Errors: {$result['errors']}");

      return $result;
    } catch (\Exception $e) {
      Log::error("DepreciationService: Error processing depreciation for today: " . $e->getMessage());
      $result['errors']++;
      return $result;
    }
  }
}
