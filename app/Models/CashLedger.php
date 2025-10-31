<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashLedger extends Model
{
    /**
     * The underlying table name.
     */
    protected $table = 'cash_ledger';

    /**
     * Mass assignable attributes.
     */
    protected $fillable = [
        'cooperative_id',
        'reference_type',
        'reference_id',
        'reference_number',
        'member_id',
        'payment_method_id',
        'transaction_date',
        'inflow',
        'outflow',
        'description',
        'status',
        'posted_by',
        'posted_at',
        'reversed_by',
        'reversed_at',
    ];

    /**
     * Attribute casting definitions.
     */
    protected $casts = [
        'transaction_date' => 'datetime',
        'inflow' => 'decimal:2',
        'outflow' => 'decimal:2',
        'posted_at' => 'datetime',
        'reversed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relationships
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * Scopes
     */
    public function scopeForCooperative($query, int $cooperativeId)
    {
        return $query->where('cooperative_id', $cooperativeId);
    }

    public function scopeBetweenDates($query, $start, $end)
    {
        return $query->whereBetween('transaction_date', [$start, $end]);
    }

    public function scopePosted($query)
    {
        return $query->where('status', 'posted');
    }

    public function scopeNotReversed($query)
    {
        return $query->whereNull('reversed_at')->where('status', '!=', 'reversed');
    }

    /**
     * Derived helpers
     */
    public function getDirectionAttribute(): string
    {
        return (float) $this->inflow > 0 ? 'in' : 'out';
    }

    public function getAmountAttribute(): float
    {
        return (float) ($this->inflow > 0 ? $this->inflow : $this->outflow);
    }
}
