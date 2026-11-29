<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Enums\PaymentMode;
use App\Http\Resources\ApiJsonResource;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;

/**
 * @mixin PaymentMethod
 */
class PaymentMethodResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'payment_mode' => $this->payment_mode?->value ?? PaymentMode::Manual->value,
            'description' => $this->description ?? '',
            'account_details' => $this->account_details,
            'requires_proof' => (bool) ($this->requires_proof ?? false),
            'icon' => $this->icon,
            'allowed_transaction_types' => $this->allowed_transaction_types ?? [],
        ];
    }
}
