<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Baris kartu stok. Hanya bisa ditambah: koreksi ditulis sebagai baris baru.
 */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_OPENING = 'opening';

    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_POS_SALE = 'pos_sale';

    public const TYPE_ORDER = 'order';

    public const TYPE_RETURN = 'return';

    public const TYPE_CANCEL = 'cancel';

    public const TYPE_DELETE = 'delete';

    public const TYPE_RESTORE = 'restore';

    /** @var array<string, string> */
    public const TYPE_LABELS = [
        self::TYPE_OPENING => 'Saldo awal',
        self::TYPE_IN => 'Masuk',
        self::TYPE_OUT => 'Keluar',
        self::TYPE_ADJUSTMENT => 'Penyesuaian',
        self::TYPE_POS_SALE => 'Penjualan kasir',
        self::TYPE_ORDER => 'Pesanan',
        self::TYPE_RETURN => 'Retur',
        self::TYPE_CANCEL => 'Batal',
        self::TYPE_DELETE => 'Hapus',
        self::TYPE_RESTORE => 'Pulihkan',
    ];

    protected $fillable = [
        'cooperative_id',
        'store_id',
        'product_id',
        'type',
        'quantity_change',
        'balance_after',
        'reference_type',
        'reference_id',
        'reference_number',
        'actor_user_id',
        'actor_name',
        'note',
        'occurred_at',
    ];

    protected $casts = [
        'quantity_change' => 'integer',
        'balance_after' => 'integer',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Baris kartu stok tidak bisa diubah; buat baris koreksi baru.'));
        static::deleting(fn () => throw new LogicException('Baris kartu stok tidak bisa dihapus; buat baris koreksi baru.'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }

    /** Tanggal pembelian di dokumen barang masuk; `occurred_at` adalah waktu stoknya dicatat. */
    public function purchaseDate(): ?string
    {
        return $this->type === self::TYPE_IN && $this->reference instanceof Inventory
            ? $this->reference->purchased_at?->format('d/m/Y')
            : null;
    }

    public function quantityIn(): int
    {
        return max(0, (int) $this->quantity_change);
    }

    public function quantityOut(): int
    {
        return max(0, -(int) $this->quantity_change);
    }
}
