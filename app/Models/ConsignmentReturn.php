<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Retur Konsinyasi: barang titipan yang kembali ke penitip, dari hitung sisa atau dicatat langsung oleh kasir. */
class ConsignmentReturn extends Model
{
    public const REASON_UNSOLD = 'unsold';

    public const REASON_NEAR_EXPIRY = 'near_expiry';

    public const REASON_EXPIRED = 'expired';

    public const REASON_REQUESTED = 'requested';

    public const STATUS_WAITING = 'waiting';

    public const STATUS_PICKED_UP = 'picked_up';

    public const STATUS_DISCARDED = 'discarded';

    protected $fillable = [
        'cooperative_id',
        'store_id',
        'member_id',
        'product_id',
        'count_id',
        'return_number',
        'quantity',
        'reason',
        'status',
        'returned_at',
        'recorded_by',
        'notified_at',
        'notified_by',
        'pickup_deadline',
        'resolved_at',
        'resolved_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'returned_at' => 'datetime',
            'notified_at' => 'datetime',
            'pickup_deadline' => 'date',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_UNSOLD => 'Tidak laku sampai akhir periode',
            self::REASON_NEAR_EXPIRY => 'Mendekati kedaluwarsa',
            self::REASON_EXPIRED => 'Lewat tanggal kedaluwarsa',
            self::REASON_REQUESTED => 'Diminta kembali penitip',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_WAITING => 'Menunggu diambil',
            self::STATUS_PICKED_UP => 'Sudah diambil',
            self::STATUS_DISCARDED => 'Dikeluarkan toko',
        ];
    }

    public function isWaiting(): bool
    {
        return $this->status === self::STATUS_WAITING;
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function consignmentCount(): BelongsTo
    {
        return $this->belongsTo(ConsignmentCount::class, 'count_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
