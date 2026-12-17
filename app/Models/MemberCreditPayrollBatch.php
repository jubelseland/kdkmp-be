<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Daftar tagihan potong gaji untuk satu pemberi kerja (dibatalkan, tidak dihapus). */
class MemberCreditPayrollBatch extends Model
{
    public const STATUS_EXPORTED = 'exported';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'cooperative_id',
        'batch_number',
        'employer_name',
        'due_until',
        'status',
        'total_billed',
        'total_deducted',
        'notes',
        'created_by',
        'imported_at',
        'imported_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'due_until' => 'date',
            'total_billed' => 'decimal:2',
            'total_deducted' => 'decimal:2',
            'imported_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_EXPORTED => 'Menunggu hasil potongan',
            self::STATUS_IMPORTED => 'Hasil sudah diimpor',
            self::STATUS_CANCELLED => 'Dibatalkan',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(MemberCreditPayrollItem::class, 'batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
