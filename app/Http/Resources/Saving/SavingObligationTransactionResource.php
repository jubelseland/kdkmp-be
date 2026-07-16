<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class SavingObligationTransactionResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_number' => $this->reference_number,
            'amount' => (float) $this->amount,
            'confirmation_status' => $this->confirmation_status,
            'description' => $this->description,
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'payment_method' => $this->when($this->relationLoaded('paymentMethod') && $this->paymentMethod, [
                'id' => $this->paymentMethod?->id,
                'name' => $this->paymentMethod?->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
