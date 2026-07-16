<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class SavingAccountDetailResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_number' => $this->account_number,
            'balance' => (float) $this->balance,
            'total_deposits' => (float) $this->total_deposits,
            'total_withdrawals' => (float) $this->total_withdrawals,
            'saving_type' => $this->when($this->relationLoaded('savingType') && $this->savingType, [
                'id' => $this->savingType?->id,
                'name' => $this->savingType?->name,
                'code' => $this->savingType?->code,
                'minimum_amount' => (float) $this->savingType?->minimum_amount,
                'is_mandatory' => $this->savingType?->is_mandatory,
                'is_withdrawable' => $this->savingType?->is_withdrawable,
                'description' => $this->savingType?->description,
            ]),
            'cooperative' => $this->when($this->relationLoaded('cooperative') && $this->cooperative, [
                'id' => $this->cooperative?->id,
                'name' => $this->cooperative?->name,
                'legal_number' => $this->cooperative?->legal_number,
                'address' => $this->cooperative?->address,
                'phone' => $this->cooperative?->phone,
                'email' => $this->cooperative?->email,
            ]),
            'recent_transactions' => SavingTransactionRecentResource::collection(
                $this->whenLoaded('savingTransactions')
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
