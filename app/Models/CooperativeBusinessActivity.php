<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CooperativeBusinessActivity extends Model
{
    protected $fillable = [
        'cooperative_id',
        'kbli_code',
        'title',
        'business_type',
        'business_type_pmk49',
        'business_phone',
        'monthly_sales_average',
        'business_duration_months',
        'synced_from_simkopdes_at',
    ];

    protected function casts(): array
    {
        return [
            'monthly_sales_average' => 'integer',
            'business_duration_months' => 'integer',
            'synced_from_simkopdes_at' => 'datetime',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
