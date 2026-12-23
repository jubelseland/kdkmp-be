<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jasa usaha anggota yang terjadi di luar aplikasi (pembukuan lama), sebagai dasar pembagian SHU. */
class ShuMigrationContribution extends Model
{
    protected $fillable = [
        'cooperative_id',
        'member_id',
        'period_year',
        'trade_amount',
        'loan_interest_amount',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'trade_amount' => 'decimal:2',
            'loan_interest_amount' => 'decimal:2',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
