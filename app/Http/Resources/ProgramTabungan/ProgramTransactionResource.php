<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class ProgramTransactionResource extends ApiJsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_number' => $this->reference_number,
            'transaction_type' => $this->transaction_type,
            'amount' => (float) $this->amount,
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'payment_method' => $this->whenLoaded('paymentMethod', function () {
                return [
                    'id' => $this->paymentMethod->id,
                    'name' => $this->paymentMethod->name,
                ];
            }),
            'confirmation_status' => $this->confirmation_status,
            'rejection_reason' => $this->rejection_reason,
            'description' => $this->description,
            'transaction_date' => $this->transaction_date->format('Y-m-d'),
            'transfer_proof' => MediaUrl::fromKey($this->transfer_proof),
            'obligation' => $this->whenLoaded('programObligation', function () {
                return [
                    'id' => $this->programObligation->id,
                    'installment_number' => $this->programObligation->installment_number,
                    'period_label' => $this->programObligation->period_label,
                ];
            }),
            'processed_by' => $this->whenLoaded('processedBy', function () {
                return [
                    'id' => $this->processedBy->id,
                    'name' => $this->processedBy->name,
                ];
            }),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
