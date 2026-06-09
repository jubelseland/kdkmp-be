<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SimkopdesFinancialAccountMapping extends Model
{
    protected $fillable = [
        'simkopdes_financial_account_id',
        'cooperative_id',
        'coa_code',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(SimkopdesFinancialAccount::class, 'simkopdes_financial_account_id');
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
