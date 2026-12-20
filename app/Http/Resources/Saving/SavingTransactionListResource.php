<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingTransaction;
use Illuminate\Http\Request;

/**
 * @mixin SavingTransaction
 */
class SavingTransactionListResource extends ApiJsonResource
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
            'description' => $this->publicDescription(),
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'saving_account' => $this->whenLoaded('savingAccount', fn () => [
                'id' => $this->savingAccount->id,
                'account_number' => $this->savingAccount->account_number,
                'saving_type' => $this->when(
                    $this->savingAccount->relationLoaded('savingType'),
                    fn () => [
                        'name' => $this->savingAccount->savingType?->name,
                        'code' => $this->savingAccount->savingType?->code,
                    ]
                ),
            ]),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
