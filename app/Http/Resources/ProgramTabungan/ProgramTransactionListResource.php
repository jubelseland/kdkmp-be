<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramTransaction;
use Illuminate\Http\Request;

/**
 * @mixin ProgramTransaction
 */
class ProgramTransactionListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_number' => $this->reference_number,
            'transaction_type' => $this->transaction_type,
            'amount' => (float) $this->amount,
            'balance_after' => (float) $this->balance_after,
            'confirmation_status' => $this->confirmation_status,
            'description' => $this->description,
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
            ]),
            'obligation' => $this->whenLoaded('programObligation', fn () => [
                'id' => $this->programObligation->id,
                'installment_number' => $this->programObligation->installment_number,
                'period_label' => $this->programObligation->period_label,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
