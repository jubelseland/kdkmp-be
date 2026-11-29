<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramTransaction;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin ProgramTransaction
 */
class ProgramTransactionDetailResource extends ApiJsonResource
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
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'confirmation_status' => $this->confirmation_status,
            'rejection_reason' => $this->rejection_reason,
            'description' => $this->description,
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'transfer_proof_url' => MediaUrl::fromKey($this->transfer_proof),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
            ]),
            'obligation' => $this->whenLoaded('programObligation', fn () => [
                'id' => $this->programObligation->id,
                'installment_number' => $this->programObligation->installment_number,
                'period_label' => $this->programObligation->period_label,
            ]),
            'processed_by' => $this->whenLoaded('processedBy', fn () => [
                'id' => $this->processedBy->id,
                'name' => $this->processedBy->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
