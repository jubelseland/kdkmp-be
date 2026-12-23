<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingAccount;
use Illuminate\Http\Request;

/**
 * @mixin SavingAccount
 */
class SavingAccountResource extends ApiJsonResource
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
            'available_balance' => $this->available_balance,
            'total_deposits' => (float) $this->total_deposits,
            'total_withdrawals' => (float) $this->total_withdrawals,
            'saving_type' => $this->whenLoaded('savingType', fn () => [
                'id' => $this->savingType->id,
                'name' => $this->savingType->name,
                'code' => $this->savingType->code,
                'description' => $this->savingType->description,
            ]),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'member_number' => $this->member->member_number,
                'full_name' => $this->member->full_name,
            ]),
            'cooperative' => $this->whenLoaded('cooperative', fn () => [
                'id' => $this->cooperative->id,
                'name' => $this->cooperative->name,
                'code' => $this->cooperative->code,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
