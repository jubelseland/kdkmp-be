<?php

namespace App\Models;

use App\Services\PosShiftService;
use Database\Factories\PosShiftFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shift kasir: dibuka dengan modal awal di laci, ditutup dengan menghitung uang fisik.
 * Selisih kas = uang dihitung - uang seharusnya (modal awal + penjualan tunai selama shift).
 */
class PosShift extends Model
{
    /** @use HasFactory<PosShiftFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'cooperative_id',
        'store_id',
        'cashier_id',
        'status',
        'open_lock',
        'opened_at',
        'opening_cash',
        'opening_note',
        'closed_at',
        'closed_by',
        'expected_cash',
        'counted_cash',
        'cash_difference',
        'closing_summary',
        'closing_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'open_lock' => 'boolean',
            'opened_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'closed_at' => 'datetime',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'closing_summary' => 'array',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PosTransaction::class);
    }

    /**
     * @param  Builder<PosShift>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', self::STATUS_OPEN);
    }

    /**
     * @param  Builder<PosShift>  $query
     */
    public function scopeClosed(Builder $query): void
    {
        $query->where('status', self::STATUS_CLOSED);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /**
     * Rekap tersimpan saat tutup, atau rekap berjalan untuk shift yang masih terbuka.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return $this->closing_summary
            ?? once(fn (): array => app(PosShiftService::class)->summarize($this));
    }

    /** Selisih kas: minus berarti kurang, plus berarti lebih. */
    public function hasCashDifference(): bool
    {
        return $this->cash_difference !== null && (float) $this->cash_difference !== 0.0;
    }
}
