<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tagihan dari satu belanja kredit anggota di kasir. Tetap terbuka selama dibayar sebagian dan lunas
 * saat sisanya nol. Tidak bisa dihapus: hanya dibatalkan (retur) atau dihapus buku (keputusan pengurus).
 *
 * "Menunggak" bukan status tersimpan, melainkan tagihan terbuka yang lewat jatuh tempo.
 */
class MemberReceivable extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_WRITTEN_OFF = 'written_off';

    protected $fillable = [
        'cooperative_id',
        'store_id',
        'member_id',
        'pos_transaction_id',
        'transaction_date',
        'due_date',
        'amount',
        'paid_amount',
        'outstanding_amount',
        'status',
        'over_limit_approved_by',
        'over_limit_reason',
        'paid_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'written_off_at',
        'written_off_by',
        'write_off_reason',
        'write_off_decision_ref',
        'write_off_account_id',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'written_off_at' => 'datetime',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_OPEN => 'Terbuka',
            'overdue' => 'Menunggak',
            self::STATUS_PAID => 'Lunas',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_WRITTEN_OFF => 'Dihapus buku',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date !== null && $this->due_date->lt(today());
    }

    /** Status untuk ditampilkan: tagihan terbuka yang lewat jatuh tempo ditampilkan sebagai menunggak. */
    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'overdue' : $this->status;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN)->whereDateBefore('due_date', today());
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function posTransaction(): BelongsTo
    {
        return $this->belongsTo(PosTransaction::class)->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(MemberReceivableAllocation::class);
    }

    public function overLimitApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'over_limit_approved_by');
    }

    public function writtenOffBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_off_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
