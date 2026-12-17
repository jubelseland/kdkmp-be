<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberCreditPayrollItem extends Model
{
    protected $fillable = ['batch_id', 'member_id', 'billed_amount', 'deducted_amount', 'payment_id'];

    protected function casts(): array
    {
        return [
            'billed_amount' => 'decimal:2',
            'deducted_amount' => 'decimal:2',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MemberCreditPayrollBatch::class, 'batch_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(MemberReceivablePayment::class, 'payment_id');
    }
}
