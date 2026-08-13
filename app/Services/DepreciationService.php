<?php

namespace App\Services;

use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class DepreciationService
{
    /**
     * Process depreciation for a single asset for a specific month/year
     *
     * @param  int  $month  (1-12)
     * @param  int  $year  (e.g., 2025)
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
                self::syncAssetBookValuesFromLatestDepreciation($asset);
                $asset->refresh();

                return $existingEntry;
            }

            $stateBefore = self::resolveBookStateBeforePeriod($asset, $month, $year);
            $bookValueBefore = $stateBefore['book_value'];
            $accumulatedDepreciationBefore = $stateBefore['accumulated_depreciation'];

            if ($bookValueBefore <= round((float) $asset->residual_value, 2) + 0.001) {
                Log::info("DepreciationService: Asset #{$asset->id} book value at or below residual before {$month}/{$year}, skipping.");

                return null;
            }

            // Calculate depreciation amount
            $depreciationAmount = $asset->calculateMonthlyDepreciation();

            if ($depreciationAmount <= 0) {
                Log::warning("DepreciationService: Depreciation amount is 0 or negative for asset #{$asset->id}, skipping.");

                return null;
            }

            // Check if depreciation would exceed residual value
            $newBookValue = $bookValueBefore - $depreciationAmount;
            if ($newBookValue < $asset->residual_value) {
                // Adjust depreciation to not go below residual value
                $depreciationAmount = $bookValueBefore - $asset->residual_value;
                Log::info("DepreciationService: Adjusting depreciation amount to {$depreciationAmount} to not exceed residual value.");

                if ($depreciationAmount <= 0) {
                    Log::info('DepreciationService: Adjusted depreciation amount is 0, skipping.');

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

            // Calculate after values (before = snapshot kronologis, bukan kolom aset yang bisa salah urutan backfill)
            $accumulatedDepreciationAfter = $accumulatedDepreciationBefore + $depreciationAmount;
            $bookValueAfter = $bookValueBefore - $depreciationAmount;

            // Ensure book value doesn't go below residual value
            if ($bookValueAfter < $asset->residual_value) {
                $bookValueAfter = $asset->residual_value;
                $accumulatedDepreciationAfter = (float) $asset->purchase_price - (float) $asset->residual_value;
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

                if (! $journalEntry) {
                    Log::error("DepreciationService: Failed to create journal entry for asset #{$asset->id}.");
                    throw new \Exception('Failed to create journal entry for depreciation.');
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

                // Sinkronkan kolom aset ke keadaan akhir periode terbaru (kronologis), bukan hanya periode ini.
                self::syncAssetBookValuesFromLatestDepreciation($asset);
                $asset->refresh();

                Log::info("DepreciationService: Successfully processed depreciation for asset #{$asset->id} for {$month}/{$year}. Amount: {$depreciationAmount}");

                return $depreciationEntry;
            });
        } catch (\Exception $e) {
            Log::error("DepreciationService: Error processing depreciation for asset #{$asset->id} for {$month}/{$year}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Nilai buku dan akumulasi **sebelum** penyusutan untuk periode (month/year),
     * dari entri penyusutan terakhir yang secara kronologis lebih awal dari periode ini.
     * Tanpa entri sebelumnya: harga perolehan dan akumulasi nol (dasar penyusutan pertama).
     *
     * Membedakan urutan backfill: bulan yang lebih baru yang diproses lebih dulu tidak boleh
     * menggeser "nilai sebelum" untuk bulan yang lebih lama.
     *
     * @return array{book_value: float, accumulated_depreciation: float}
     */
    protected static function resolveBookStateBeforePeriod(FixedAsset $asset, int $month, int $year): array
    {
        $previous = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where(function ($q) use ($year, $month) {
                $q->where('period_year', '<', $year)
                    ->orWhere(function ($q2) use ($year, $month) {
                        $q2->where('period_year', $year)->where('period_month', '<', $month);
                    });
            })
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->first();

        if ($previous !== null) {
            return [
                'book_value' => (float) $previous->book_value_after,
                'accumulated_depreciation' => (float) $previous->accumulated_depreciation_after,
            ];
        }

        return [
            'book_value' => (float) $asset->purchase_price,
            'accumulated_depreciation' => 0.0,
        ];
    }

    /**
     * Selaraskan nilai buku dan akumulasi pada model aset dengan baris riwayat penyusutan terbaru.
     * Memperbaiki ketidakkonsistenan (mis. penyusutan tercatat di riwayat tetapi kolom aset tidak ter-update).
     */
    /**
     * Sinkronkan nilai buku & akumulasi pada aset dari riwayat penyusutan (dipanggil setelah hapus/tambah entri).
     */
    public static function refreshFixedAssetBookValues(FixedAsset $asset): void
    {
        self::syncAssetBookValuesFromLatestDepreciation($asset);
    }

    protected static function syncAssetBookValuesFromLatestDepreciation(FixedAsset $asset): void
    {
        $latest = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->first();

        if ($latest === null) {
            $asset->current_book_value = $asset->purchase_price;
            $asset->accumulated_depreciation = 0;

            if ($asset->status === 'fully_depreciated') {
                $asset->status = 'active';
            }

            $asset->save();

            Log::info("DepreciationService: Aset #{$asset->id} disetel ulang ke harga perolehan (tidak ada riwayat penyusutan).");

            return;
        }

        $bvAfter = round((float) $latest->book_value_after, 2);
        $accAfter = round((float) $latest->accumulated_depreciation_after, 2);
        $bvCurrent = round((float) $asset->current_book_value, 2);
        $accCurrent = round((float) $asset->accumulated_depreciation, 2);

        if ($bvCurrent === $bvAfter && $accCurrent === $accAfter) {
            return;
        }

        $asset->current_book_value = $latest->book_value_after;
        $asset->accumulated_depreciation = $latest->accumulated_depreciation_after;

        if ($asset->isFullyDepreciated()) {
            $asset->status = 'fully_depreciated';
        }

        $asset->save();

        Log::info("DepreciationService: Disinkronkan nilai buku aset #{$asset->id} dari riwayat penyusutan terbaru.");
    }

    /**
     * Create journal entry for depreciation
     */
    protected static function createDepreciationJournal(
        FixedAsset $asset,
        Carbon $depreciationDate,
        float $depreciationAmount
    ): ?JournalEntry {
        try {
            // Load required relationships
            $asset->load(['depreciationAccount', 'accumulationAccount']);

            if (! $asset->depreciationAccount) {
                Log::error("DepreciationService: Depreciation account not found for asset #{$asset->id}.");

                return null;
            }

            if (! $asset->accumulationAccount) {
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
            Log::error("DepreciationService: Error creating journal entry for asset #{$asset->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Process depreciation for all active assets for a specific month/year
     *
     * @param  int  $month  (1-12)
     * @param  int  $year  (e.g., 2025)
     * @param  int|null  $cooperativeId  Optional: filter by cooperative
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
            Log::info("DepreciationService: Processing depreciation for all assets for {$month}/{$year}".($cooperativeId ? " (cooperative: {$cooperativeId})" : ''));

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
            Log::error('DepreciationService: Error processing depreciation for all assets: '.$e->getMessage());
            $result['errors']++;

            return $result;
        }
    }

    /**
     * Proses penyusutan untuk setiap bulan dalam rentang [periodStart, periodEnd] (inklusif), format YYYY-MM.
     *
     * @return array{processed: int, skipped: int, errors: int, month_count: int}
     *
     * @throws InvalidArgumentException Format atau urutan periode tidak valid
     */
    public static function processDepreciationForPeriodRange(
        string $periodStartYyyyMm,
        string $periodEndYyyyMm,
        ?int $cooperativeId = null
    ): array {
        try {
            $start = Carbon::createFromFormat('Y-m', $periodStartYyyyMm)->startOfMonth();
            $end = Carbon::createFromFormat('Y-m', $periodEndYyyyMm)->startOfMonth();
        } catch (\Throwable) {
            throw new InvalidArgumentException('Format periode harus YYYY-MM (contoh: 2024-02).');
        }

        if ($start->gt($end)) {
            throw new InvalidArgumentException('Awal periode tidak boleh setelah akhir periode.');
        }

        $totals = [
            'processed' => 0,
            'skipped' => 0,
            'errors' => 0,
            'month_count' => 0,
        ];

        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $monthResult = self::processDepreciationForAllAssets(
                (int) $cursor->month,
                (int) $cursor->year,
                $cooperativeId
            );
            $totals['processed'] += $monthResult['processed'];
            $totals['skipped'] += $monthResult['skipped'];
            $totals['errors'] += $monthResult['errors'];
            $totals['month_count']++;

            $cursor->addMonth();
        }

        Log::info('DepreciationService: Completed period range '.$start->format('Y-m').' to '.$end->format('Y-m').". Processed: {$totals['processed']}, Skipped: {$totals['skipped']}, Errors: {$totals['errors']}");

        return $totals;
    }

    /**
     * Sinkron otomatis: untuk tiap aset aktif, proses penyusutan bulan-per-bulan mulai bulan pertama layak
     * (bulan setelah pembelian) sampai bulan kalender berjalan (inklusif). Periode yang sudah punya entri dilewati
     * (idempotent). Cocok untuk satu tombol panel pengguna akhir mengganti beberapa mode manual.
     *
     * @return array{processed: int, skipped: int, errors: int}
     */
    public static function syncDepreciationCatchUpToCurrentMonth(?int $cooperativeId = null): array
    {
        $totals = [
            'processed' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        $query = FixedAsset::query()->where('status', 'active');

        if ($cooperativeId !== null) {
            $query->where('cooperative_id', $cooperativeId);
        }

        $endInclusive = now()->startOfMonth();

        foreach ($query->get() as $asset) {
            $assetId = (int) $asset->id;
            $start = $asset->purchase_date->copy()->startOfMonth()->addMonth();

            if ($start->gt($endInclusive)) {
                continue;
            }

            $cursor = $start->copy();

            while ($cursor->lte($endInclusive)) {
                $month = (int) $cursor->month;
                $year = (int) $cursor->year;

                $fresh = FixedAsset::query()->find($assetId);

                if ($fresh === null || $fresh->status !== 'active') {
                    break;
                }

                $existedBefore = DepreciationEntry::query()
                    ->where('fixed_asset_id', $assetId)
                    ->where('period_month', $month)
                    ->where('period_year', $year)
                    ->exists();

                $entry = self::processDepreciation($fresh, $month, $year);

                if ($entry !== null && $existedBefore) {
                    $totals['skipped']++;
                } elseif ($entry !== null && ! $existedBefore) {
                    $totals['processed']++;
                } else {
                    $after = FixedAsset::query()->find($assetId);

                    if ($after === null || $after->status !== 'active') {
                        break;
                    }

                    $stateBefore = self::resolveBookStateBeforePeriod($after, $month, $year);
                    $monthly = $after->calculateMonthlyDepreciation();
                    $residual = round((float) $after->residual_value, 2);

                    if ($monthly <= 0 || $stateBefore['book_value'] <= $residual + 0.001) {
                        $totals['skipped']++;
                    } else {
                        $totals['errors']++;
                    }
                }

                $cursor->addMonth();
            }
        }

        Log::info("DepreciationService: Catch-up through {$endInclusive->format('Y-m')} complete. Processed: {$totals['processed']}, Skipped: {$totals['skipped']}, Errors: {$totals['errors']}");

        return $totals;
    }

    /**
     * Process depreciation for previous month (useful for scheduled jobs)
     *
     * @param  int|null  $cooperativeId  Optional: filter by cooperative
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
     * @param  int|null  $cooperativeId  Optional: filter by cooperative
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
            Log::error('DepreciationService: Error processing depreciation for today: '.$e->getMessage());
            $result['errors']++;

            return $result;
        }
    }
}
