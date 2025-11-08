<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalEntryDetail extends Model
{
    protected $fillable = [
        'journal_entry_id',
        'chart_of_account_id',
        'debit_amount',
        'credit_amount',
        'description',
        'reference',
        'order',
    ];

    protected $casts = [
        'debit_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($detail) {
            // Validasi: salah satu debit atau credit harus > 0, tidak boleh keduanya > 0
            $hasDebit = $detail->debit_amount > 0;
            $hasCredit = $detail->credit_amount > 0;

            if ($hasDebit && $hasCredit) {
                throw new \InvalidArgumentException('Detail jurnal tidak boleh memiliki debit dan kredit sekaligus.');
            }

            if (!$hasDebit && !$hasCredit) {
                throw new \InvalidArgumentException('Detail jurnal harus memiliki debit atau kredit.');
            }
        });
    }

    /**
     * Get the journal entry that owns the detail.
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * Get the chart of account.
     */
    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    /**
     * Get the amount (debit or credit).
     */
    public function getAmountAttribute(): float
    {
        return (float) ($this->debit_amount > 0 ? $this->debit_amount : $this->credit_amount);
    }

    /**
     * Check if this is a debit entry.
     */
    public function isDebit(): bool
    {
        return $this->debit_amount > 0;
    }

    /**
     * Check if this is a credit entry.
     */
    public function isCredit(): bool
    {
        return $this->credit_amount > 0;
    }
}
