<?php

namespace App\Models;

use App\Services\AccountingPeriodLockService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class JournalEntry extends Model
{
    use SoftDeletes;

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
                $journalEntry->journal_number = static::generateJournalNumber(
                    $journalEntry->cooperative_id,
                    $journalEntry->journal_type,
                    $journalEntry->journal_date
                );
            }
        });

        static::updating(function (self $journalEntry) {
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

        $periodDate = $journalDate ? Carbon::parse($journalDate) : now();
        $typeCode = static::journalTypeCode($journalType ?? 'general');
        $prefix = sprintf('%s/%s/%s', $typeCode, $periodDate->format('Y'), $periodDate->format('m'));

        $lastNumber = static::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('journal_type', $journalType ?? 'general')
            ->where('journal_date', '>=', $periodDate->copy()->startOfMonth()->toDateString())
            ->where('journal_date', '<=', $periodDate->copy()->endOfMonth()->toDateString())
            ->where('journal_number', 'like', "{$prefix}/%")
            ->orderBy('journal_number', 'desc')
            ->lockForUpdate()
            ->value('journal_number');

        if ($lastNumber) {
            $lastSequence = (int) Str::afterLast($lastNumber, '/');
            $sequence = $lastSequence + 1;
        } else {
            $sequence = 1;
        }

        return sprintf('%s/%04d', $prefix, $sequence);
    }

    protected static function journalTypeCode(string $journalType): string
    {
        return match ($journalType) {
            'general' => 'JU',
            'auto' => 'OT',
            'adjusting' => 'ADJ',
            'closing' => 'CLS',
            'opening_balance' => 'OB',
            default => 'JU',
        };
    }

    /**
     * Get the cooperative that owns the journal entry.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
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
        return $query->where('status', 'reversed');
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
