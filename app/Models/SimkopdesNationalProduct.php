<?php

namespace App\Models;

use Database\Factories\SimkopdesNationalProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SimkopdesNationalProduct extends Model
{
    /** @use HasFactory<SimkopdesNationalProductFactory> */
    use HasFactory;

    protected $fillable = [
        'product_code',
        'name',
        'barcode',
        'synced_from_simkopdes_at',
    ];

    protected function casts(): array
    {
        return [
            'synced_from_simkopdes_at' => 'datetime',
        ];
    }

    public function isFallback(): bool
    {
        return $this->product_code === (string) config('simkopdes.fallback_unmapped_product_code');
    }
}
