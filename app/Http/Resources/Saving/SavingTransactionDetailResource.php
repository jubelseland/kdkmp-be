<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class SavingTransactionDetailResource extends ApiJsonResource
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
            'saving_account' => $this->when($this->relationLoaded('savingAccount') && $this->savingAccount, [
                'id' => $this->savingAccount?->id,
                'account_number' => $this->savingAccount?->account_number,
                'saving_type' => $this->when(
                    $this->savingAccount?->relationLoaded('savingType') && $this->savingAccount?->savingType,
                    [
                        'id' => $this->savingAccount?->savingType?->id,
                        'name' => $this->savingAccount?->savingType?->name,
                        'code' => $this->savingAccount?->savingType?->code,
                        'description' => $this->savingAccount?->savingType?->description,
                    ]
                ),
            ]),
            'payment_method' => $this->when($this->relationLoaded('paymentMethod') && $this->paymentMethod, [
                'id' => $this->paymentMethod?->id,
                'name' => $this->paymentMethod?->name,
                'description' => $this->paymentMethod?->description ?? null,
            ]),
            'member' => $this->when(
                $this->relationLoaded('savingAccount')
                    && $this->savingAccount?->relationLoaded('member')
                    && $this->savingAccount?->member,
                [
                    'id' => $this->savingAccount?->member?->id,
                    'member_number' => $this->savingAccount?->member?->member_number,
                    'full_name' => $this->savingAccount?->member?->full_name,
                ]
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
