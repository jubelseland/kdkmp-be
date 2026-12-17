<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan satu proses jasa simpanan bulanan.
 */
class SavingInterestRun extends Model
{
    protected $fillable = [
        'cooperative_id',
        'period',
        'total_gross',
        'total_tax',
        'total_net',
        'details',
        'processed_by',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'total_gross' => 'decimal:2',
            'total_tax' => 'decimal:2',
            'total_net' => 'decimal:2',
            'details' => 'array',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
