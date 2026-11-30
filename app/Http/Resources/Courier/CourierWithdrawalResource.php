<?php

declare(strict_types=1);

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\CourierWithdrawal;
use Illuminate\Http\Request;

/**
 * @mixin CourierWithdrawal
 */
class CourierWithdrawalResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'withdrawal_number' => $this->withdrawal_number,
            'amount' => (int) $this->amount,
            'status' => $this->status,
            'bank_account' => $this->whenLoaded('courierBank', fn () => $this->courierBank ? [
                'bank_name' => $this->courierBank->bank_name,
                'account_number' => $this->courierBank->account_number,
                'account_holder_name' => $this->courierBank->account_holder_name,
            ] : null),
            'request_date' => $this->request_date?->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'disbursement_date' => $this->disbursement_date?->format('Y-m-d'),
            'approval_notes' => $this->approval_notes,
            'bank_reference_number' => $this->bank_reference_number,
        ];
    }
}
