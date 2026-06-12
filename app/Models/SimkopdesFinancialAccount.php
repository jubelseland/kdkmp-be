<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SimkopdesFinancialAccount extends Model
{
    protected $fillable = [
        'section',
        'account_code',
        'account_name',
        'is_amount',
        'normal',
        'sort_order',
    ];

    protected $casts = [
        'is_amount' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function mappings(): HasMany
    {
        return $this->hasMany(SimkopdesFinancialAccountMapping::class);
    }

    public function getSectionLabelAttribute(): string
    {
        return $this->section === 'is' ? 'Laba Rugi' : 'Posisi Keuangan';
    }
}
