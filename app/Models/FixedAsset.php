<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use RuntimeException;

class FixedAsset extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'asset_code',
        'asset_name',
        'asset_type',
        'purchase_date',
        'purchase_price',
        'payment_method_type',
        'depreciation_method',
        'useful_life_value',
        'useful_life_unit',
        'residual_value',
        'current_book_value',
        'accumulated_depreciation',
        'chart_of_account_id',
        'depreciation_account_id',
        'accumulation_account_id',
        'status',
        'notes',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'purchase_price' => 'decimal:2',
        'residual_value' => 'decimal:2',
        'current_book_value' => 'decimal:2',
        'accumulated_depreciation' => 'decimal:2',
        'useful_life_value' => 'integer',
    ];

    /**
     * Boot the model.
     */
    /**
     * Atribut master yang tidak boleh diubah dari form setelah terikat buku (posted) atau ada penyusutan.
     *
     * Catatan: current_book_value dan accumulated_depreciation tidak dikunci di sini — keduanya diperbarui
     * oleh sistem (penyusutan). Form tidak menyediakan input untuk mengubahnya secara manual.
     *
     * @var array<int, string>
     */
    public const ACCOUNTING_LOCKED_ATTRIBUTES = [
        'asset_type',
        'purchase_date',
        'purchase_price',
        'payment_method_type',
        'depreciation_method',
        'useful_life_value',
        'useful_life_unit',
        'residual_value',
        'chart_of_account_id',
        'depreciation_account_id',
        'accumulation_account_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (FixedAsset $asset) {
            if (empty($asset->asset_code)) {
                $asset->asset_code = self::generateAssetCode($asset->cooperative_id);
            }

            // Set initial book value = purchase price
            if (empty($asset->current_book_value)) {
                $asset->current_book_value = $asset->purchase_price;
            }
        });

        static::updating(function (FixedAsset $asset) {
            if (! $asset->financialFieldsAreLocked()) {
                return;
            }

            foreach (self::ACCOUNTING_LOCKED_ATTRIBUTES as $attribute) {
                if ($asset->isDirty($attribute)) {
                    $asset->setAttribute($attribute, $asset->getOriginal($attribute));
                }
            }
        });

        static::deleting(function (FixedAsset $asset) {
            if (! $asset->canBeDeleted()) {
                throw new RuntimeException($asset->deleteBlockedReason() ?? 'Aset tidak dapat dihapus.');
            }
        });

        static::deleted(function (FixedAsset $asset) {
            if ($asset->isForceDeleting()) {
                return;
            }

            JournalEntry::query()
                ->where('reference_type', self::class)
                ->where('reference_id', $asset->getKey())
                ->where('status', 'draft')
                ->each(fn (JournalEntry $journal) => $journal->delete());
        });
    }

    /**
     * Field akuntansi / dasar penyusutan dikunci setelah jurnal referensi diposting atau ada riwayat penyusutan.
     */
    public function financialFieldsAreLocked(): bool
    {
        if (! $this->exists) {
            return false;
        }

        if ($this->depreciationEntries()->exists()) {
            return true;
        }

        return JournalEntry::query()
            ->where('reference_type', self::class)
            ->where('reference_id', $this->getKey())
            ->where('status', 'posted')
            ->exists();
    }

    /**
     * Penghapusan (soft delete) diizinkan hanya jika belum ada bukti di buku besar yang diposting dan belum ada penyusutan.
     */
    public function canBeDeleted(): bool
    {
        if ($this->depreciationEntries()->exists()) {
            return false;
        }

        return ! JournalEntry::query()
            ->where('reference_type', self::class)
            ->where('reference_id', $this->getKey())
            ->where('status', 'posted')
            ->exists();
    }

    public function deleteBlockedReason(): ?string
    {
        if ($this->depreciationEntries()->exists()) {
            return 'Aset yang sudah memiliki riwayat penyusutan tidak dapat dihapus. Lakukan penyesuaian melalui jurnal jika diperlukan.';
        }

        if (JournalEntry::query()
            ->where('reference_type', self::class)
            ->where('reference_id', $this->getKey())
            ->where('status', 'posted')
            ->exists()) {
            return 'Aset yang memiliki jurnal yang sudah diposting tidak dapat dihapus. Gunakan jurnal pembalik atau penyesuaian.';
        }

        return null;
    }

    /**
     * Generate unique asset code
     * Format: ASET-{YYYYMMDD}-{SEQUENCE}
     * Unique per cooperative (database should have composite unique: cooperative_id + asset_code)
     *
     * Termasuk baris soft-deleted dalam penomoran: kode tetap ada di DB dan memenuhi unique index,
     * sehingga tanpa ini nomor urut bisa bentrok setelah hapus (soft).
     */
    public static function generateAssetCode(?int $cooperativeId = null): string
    {
        $datePart = now()->format('Ymd');
        $prefix = 'ASET-'.$datePart.'-';

        // Build query with lockForUpdate to prevent race conditions.
        // withTrashed(): urutan harus melihat semua baris termasuk yang di-soft-delete.
        $query = self::withTrashed()
            ->where('asset_code', 'LIKE', $prefix.'%')
            ->orderBy('asset_code', 'desc')
            ->lockForUpdate();

        // Filter by cooperative if provided
        if ($cooperativeId) {
            $query->where('cooperative_id', $cooperativeId);
        }

        $lastAsset = $query->first();

        if ($lastAsset && preg_match('/-(\d{4})$/', $lastAsset->asset_code, $matches)) {
            $sequence = intval($matches[1]) + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get the cooperative that owns the asset.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the chart of account for the asset.
     */
    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id');
    }

    /**
     * Get the depreciation expense account.
     */
    public function depreciationAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'depreciation_account_id');
    }

    /**
     * Get the accumulation account.
     */
    public function accumulationAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'accumulation_account_id');
    }

    /**
     * Get the depreciation entries for the asset.
     */
    public function depreciationEntries(): HasMany
    {
        return $this->hasMany(DepreciationEntry::class);
    }

    /**
     * Get the journal entry for purchase (if any).
     */
    public function purchaseJournalEntry()
    {
        return JournalEntry::where('reference_type', self::class)
            ->where('reference_id', $this->id)
            ->where('notes', 'LIKE', '%Pembelian Aset%')
            ->first();
    }

    /**
     * Calculate monthly depreciation amount
     */
    public function calculateMonthlyDepreciation(): float
    {
        if ($this->depreciation_method === 'straight_line') {
            $depreciableAmount = $this->purchase_price - $this->residual_value;

            // Convert useful life to months
            $totalMonths = $this->useful_life_unit === 'months'
                ? $this->useful_life_value
                : $this->useful_life_value * 12;

            return $totalMonths > 0 ? $depreciableAmount / $totalMonths : 0;
        }

        return 0;
    }

    /**
     * Check if asset is fully depreciated
     */
    public function isFullyDepreciated(): bool
    {
        return $this->current_book_value <= $this->residual_value;
    }

    /**
     * Get remaining useful life in months
     */
    public function getRemainingUsefulLifeMonths(): int
    {
        // Convert useful life to months
        $totalMonths = $this->useful_life_unit === 'months'
            ? $this->useful_life_value
            : $this->useful_life_value * 12;

        $depreciatedMonths = $this->depreciationEntries()->count();

        return max(0, $totalMonths - $depreciatedMonths);
    }

    /**
     * Get useful life unit label (for display)
     */
    public function getUsefulLifeUnitLabel(): string
    {
        return $this->useful_life_unit === 'months' ? 'Bulan' : 'Tahun';
    }

    /**
     * Get formatted useful life (value + unit label)
     */
    public function getFormattedUsefulLife(): string
    {
        return $this->useful_life_value.' '.$this->getUsefulLifeUnitLabel();
    }
}
