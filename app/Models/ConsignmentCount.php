<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hitung sisa barang titipan seorang penitip. Hak penitip baru boleh dibayar sesudah hitungan ini. */
class ConsignmentCount extends Model
{
    /** Akhir periode: semua sisa yang layak jual dikembalikan sebagai Retur Konsinyasi. */
    public const REASON_PERIOD_END = 'period_end';

    /** Penitip mengambil uang lebih awal: sisanya tetap dijual sampai akhir periode. */
    public const REASON_PAYOUT = 'payout';

    protected $fillable = [
        'cooperative_id',
        'store_id',
        'member_id',
        'count_number',
        'reason',
        'counted_at',
        'counted_by',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return ['counted_at' => 'datetime'];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_PERIOD_END => 'Akhir periode',
            self::REASON_PAYOUT => 'Penitip mengambil uang',
        ];
    }

    public function reasonLabel(): string
    {
        return self::reasonLabels()[$this->reason] ?? $this->reason;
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
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ConsignmentCountItem::class);
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
