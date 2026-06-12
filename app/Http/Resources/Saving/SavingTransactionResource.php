<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class SavingTransactionResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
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
            'transfer_proof' => MediaUrl::fromKey($this->transfer_proof),
            'saving_account' => $this->when($this->relationLoaded('savingAccount') && $this->savingAccount, [
                'id' => $this->savingAccount?->id,
                'account_number' => $this->savingAccount?->account_number,
                'saving_type' => $this->when($this->savingAccount?->relationLoaded('savingType') && $this->savingAccount?->savingType, [
                    'id' => $this->savingAccount?->savingType?->id,
                    'name' => $this->savingAccount?->savingType?->name,
                    'code' => $this->savingAccount?->savingType?->code,
                ]),
            ]),
            'payment_method' => $this->when($this->relationLoaded('paymentMethod') && $this->paymentMethod, [
                'id' => $this->paymentMethod?->id,
                'name' => $this->paymentMethod?->name,
                'type' => $this->paymentMethod?->type,
            ]),
            'processed_by' => $this->when($this->relationLoaded('processedBy') && $this->processedBy, [
                'id' => $this->processedBy?->id,
                'name' => $this->processedBy?->name,
            ]),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
