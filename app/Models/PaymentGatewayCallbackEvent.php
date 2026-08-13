<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewayCallbackEvent extends Model
{
    protected $fillable = [
        'provider',
        'payment_request_id',
        'external_trx_id',
        'payment_gateway_session_id',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewaySession::class, 'payment_gateway_session_id');
    }
}
