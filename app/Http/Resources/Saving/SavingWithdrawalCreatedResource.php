<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingWithdrawal;
use Illuminate\Http\Request;

/**
 * @mixin SavingWithdrawal
 */
class SavingWithdrawalCreatedResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bank_reference_number' => $this->bank_reference_number,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'request_date' => $this->request_date?->format('Y-m-d'),
        ];
    }
}
