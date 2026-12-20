<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChartOfAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'code',
        'name',
        'account_type',
        'category',
        'cash_flow_category',
        'normal_balance',
        'parent_id',
        'level',
        'order',
        'is_active',
        'is_locked',
        'description',
    ];

    protected $casts = [
        'level' => 'integer',
        'order' => 'integer',
        'is_active' => 'boolean',
        'is_locked' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Koperasi pemilik COA ini (null = COA global).
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the parent account.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'parent_id');
    }

    /**
     * Get the child accounts.
     */
    public function children(): HasMany
    {
        return $this->hasMany(ChartOfAccount::class, 'parent_id')->orderBy('order');
    }

    /**
     * Get the journal entry details for this account.
     */
    public function journalEntryDetails(): HasMany
    {
        return $this->hasMany(JournalEntryDetail::class);
    }

    /**
     * Scope a query to only include active accounts.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to filter by account type.
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('account_type', $type);
    }

    /**
     * Scope a query to only include root accounts (no parent).
     */
    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Scope a query to order by account type and order.
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('account_type')
            ->orderBy('level')
            ->orderBy('order')
            ->orderBy('code');
    }

    /**
     * Hanya COA global (bawaan sistem, cooperative_id = null).
     */
    public function scopeGlobal(Builder $query): Builder
    {
        return $query->whereNull('cooperative_id');
    }

    /**
     * COA yang tersedia untuk koperasi tertentu:
     * COA global + COA milik koperasi itu sendiri.
     */
    public function scopeForCooperative(Builder $query, int $cooperativeId): Builder
    {
        $table = (new self)->getTable();

        return $query->where(function (Builder $q) use ($cooperativeId, $table) {
            $q->whereNull("{$table}.cooperative_id")
                ->orWhere("{$table}.cooperative_id", $cooperativeId);
        });
    }

    /**
     * Akun kas, bank, dan sub-rekening yang diklasifikasi setara kas (untuk laporan arus kas).
     */
    public function scopeCashEquivalent(Builder $query): Builder
    {
        return $query->where('cash_flow_category', 'cash_equivalent')
            ->where('is_active', true);
    }

    public function isGlobal(): bool
    {
        return $this->cooperative_id === null;
    }

    /**
     * Get account type label in Indonesian.
     */
    public function getAccountTypeLabelAttribute(): string
    {
        return match ($this->account_type) {
            'asset' => 'Aset',
            'liability' => 'Liabilitas',
            'equity' => 'Ekuitas',
            'revenue' => 'Pendapatan',
            'expense' => 'Beban',
            default => $this->account_type,
        };
    }

    /**
     * Get normal balance label in Indonesian.
     */
    public function getNormalBalanceLabelAttribute(): string
    {
        return match ($this->normal_balance) {
            'debit' => 'Debit',
            'credit' => 'Kredit',
            default => $this->normal_balance,
        };
    }

    /**
     * Akun kontra: saldo normalnya berlawanan dengan sisi alami jenis akunnya
     * (mis. penyisihan aset bersaldo kredit, prive ekuitas bersaldo debit).
     */
    public function isContra(): bool
    {
        $naturalSide = in_array($this->account_type, ['asset', 'expense'], true) ? 'debit' : 'credit';

        return $this->normal_balance !== $naturalSide;
    }

    /**
     * Check if account can be deleted (no transactions and no children).
     */
    public function canBeDeleted(): bool
    {
        return ! $this->is_locked
            && $this->children()->count() === 0
            && ! $this->journalEntryDetails()->exists();
    }

    /**
     * Get full account code with parent hierarchy.
     */
    public function getFullCodeAttribute(): string
    {
        $codes = [];
        $account = $this;

        while ($account) {
            array_unshift($codes, $account->code);
            $account = $account->parent;
        }

        return implode('.', $codes);
    }
}
