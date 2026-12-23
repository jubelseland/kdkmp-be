<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use App\Services\AccountingPeriodLockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class JournalEntry extends Model
{
    use SoftDeletes;

    public const GENERATED_CARRY_FORWARD_NOTE = 'Jurnal Saldo Awal - Generate otomatis';

    protected $fillable = [
        'cooperative_id',
        'journal_number',
        'journal_date',
        'description',
        'journal_type',
        'reference_type',
        'reference_id',
        'status',
        'posted_by',
        'posted_at',
        'reversed_by',
        'reversed_at',
        'reversal_of_id',
        'notes',
    ];

    protected $casts = [
        'journal_date' => 'date',
        'posted_at' => 'datetime',
        'reversed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($journalEntry) {
            if ($journalEntry->cooperative_id && $journalEntry->journal_date) {
                app(AccountingPeriodLockService::class)->assertUnlocked(
                    (int) $journalEntry->cooperative_id,
                    $journalEntry->journal_date,
                    'Pembuatan jurnal'
                );
            }

            if (empty($journalEntry->journal_number)) {
                $journalEntry->journal_number = NumberGenerator::generateJournalNumber(
                    (int) $journalEntry->cooperative_id,
                    $journalEntry->journal_type,
                    $journalEntry->journal_date
                );
            }
        });

        static::updating(function (self $journalEntry) {
            $journalEntry->assertPostedJournalNotModified();

            if (! $journalEntry->cooperative_id || ! $journalEntry->journal_date) {
                return;
            }

            app(AccountingPeriodLockService::class)->assertUnlocked(
                (int) $journalEntry->cooperative_id,
                $journalEntry->getOriginal('journal_date') ?? $journalEntry->journal_date,
                'Perubahan jurnal'
            );
        });

        static::deleting(function (self $journalEntry) {
            if ($journalEntry->isFinalized()) {
                throw new \RuntimeException('Jurnal yang sudah diposting tidak dapat dihapus. Gunakan jurnal pembalik.');
            }

            if (! $journalEntry->cooperative_id || ! $journalEntry->journal_date) {
                return;
            }

            app(AccountingPeriodLockService::class)->assertUnlocked(
                (int) $journalEntry->cooperative_id,
                $journalEntry->journal_date,
                'Penghapusan jurnal'
            );
        });
    }

    protected static function generateJournalNumber(
        ?int $cooperativeId,
        ?string $journalType = null,
        mixed $journalDate = null
    ): string {
        if (! $cooperativeId) {
            throw new \RuntimeException('Gagal membuat nomor jurnal: cooperative_id tidak boleh kosong.');
        }

        return NumberGenerator::generateJournalNumber($cooperativeId, $journalType, $journalDate);
    }

    protected static function journalTypeCode(string $journalType): string
    {
        return NumberGenerator::journalTypeCode($journalType);
    }

    /**
     * Get the cooperative that owns the journal entry.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Jurnal asli yang dibalik oleh jurnal ini (null bila ini bukan jurnal pembalik).
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * Jurnal pembalik dari jurnal ini.
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /**
     * Jurnal yang sudah diposting (atau berstatus reversed dari cara lama) tidak boleh diubah isinya.
     */
    public function isFinalized(): bool
    {
        return in_array($this->getOriginal('status') ?? $this->status, ['posted', 'reversed'], true);
    }

    /**
     * Pada jurnal yang sudah diposting hanya penanda pembalikan dan catatan yang boleh berubah.
     *
     * @throws \RuntimeException
     */
    public function assertPostedJournalNotModified(): void
    {
        if (! $this->isFinalized()) {
            return;
        }

        $changed = array_diff(array_keys($this->getDirty()), ['reversed_by', 'reversed_at', 'notes', 'updated_at', 'deleted_at']);

        if ($changed !== []) {
            throw new \RuntimeException('Jurnal yang sudah diposting tidak dapat diubah ('.implode(', ', $changed).'). Gunakan jurnal pembalik.');
        }
    }

    public function isReversal(): bool
    {
        return $this->reversal_of_id !== null;
    }

    /**
     * Hanya jurnal asli, tanpa jurnal pembalik.
     */
    public function scopeOriginals($query)
    {
        return $query->whereNull('reversal_of_id');
    }

    /**
     * Get the journal entry details.
     */
    public function details(): HasMany
    {
        return $this->hasMany(JournalEntryDetail::class)->orderBy('order');
    }

    /**
     * Get the user who posted the journal entry.
     */
    public function postedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * Get the user who reversed the journal entry.
     */
    public function reversedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * Scope a query to only include posted entries.
     */
    public function scopePosted($query)
    {
        return $query->where('status', 'posted');
    }

    /**
     * Scope a query to only include draft entries.
     */
    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    /**
     * Scope a query to only include reversed entries.
     */
    public function scopeReversed($query)
    {
        // Status 'reversed' hanya ada pada data lama; sekarang jurnal yang dibalik tetap posted dengan reversed_at terisi.
        return $query->where(fn ($q) => $q->whereNotNull('reversed_at')->orWhere('status', 'reversed'));
    }

    /**
     * Status untuk tampilan: jurnal posted yang sudah dibalik ditampilkan sebagai 'reversed'.
     */
    public function getDisplayStatusAttribute(): string
    {
        return $this->reversed_at !== null ? 'reversed' : (string) $this->status;
    }

    /**
     * Scope a query to filter by journal type.
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('journal_type', $type);
    }

    /**
     * Scope a query to only include manual entries (general, adjusting, closing).
     */
    public function scopeManual($query)
    {
        return $query->whereIn('journal_type', ['general', 'adjusting', 'closing']);
    }

    /**
     * Scope a query to only include automatic entries.
     */
    public function scopeAutomatic($query)
    {
        return $query->where('journal_type', 'auto');
    }

    /**
     * Get journal type label in Indonesian.
     */
    public function getJournalTypeLabelAttribute(): string
    {
        return match ($this->journal_type) {
            'general' => 'Jurnal Umum',
            'auto' => 'Jurnal Otomatis',
            'adjusting' => 'Jurnal Penyesuaian',
            'closing' => 'Jurnal Penutup',
            'opening_balance' => 'Saldo Awal',
            default => $this->journal_type,
        };
    }

    /**
     * Scope a query to filter by date range.
     */
    public function scopeBetweenDates($query, $start, $end)
    {
        return $query->whereBetween('journal_date', [$start, $end]);
    }

    /**
     * Calculate total debit amount.
     */
    public function getTotalDebitAttribute(): float
    {
        return (float) $this->details()->sum('debit_amount');
    }

    /**
     * Calculate total credit amount.
     */
    public function getTotalCreditAttribute(): float
    {
        return (float) $this->details()->sum('credit_amount');
    }

    /**
     * Check if journal entry is balanced (total debit = total credit).
     */
    public function isBalanced(): bool
    {
        return abs($this->total_debit - $this->total_credit) < 0.01; // Allow small floating point difference
    }

    /**
     * Check if journal entry can be posted.
     */
    /**
     * Jurnal saldo awal hasil pembuatan otomatis tahunan (fitur yang sudah dihapus). Laporan menjumlahkan
     * semua jurnal sejak awal, sehingga memposting jurnal ini menghitung saldo lama dua kali.
     */
    public function isGeneratedCarryForward(): bool
    {
        return $this->journal_type === 'opening_balance'
            && str_starts_with((string) $this->notes, self::GENERATED_CARRY_FORWARD_NOTE);
    }

    public function canBePosted(): bool
    {
        return $this->status === 'draft'
            && $this->isBalanced()
            && $this->details()->count() >= 2; // Minimum 2 entries for double-entry
    }

    /**
     * Check if journal entry can be reversed.
     */
    public function canBeReversed(): bool
    {
        return $this->status === 'posted' && $this->reversed_at === null;
    }
}
