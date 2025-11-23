<?php

namespace App\Http\Resources\Courier;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourierWithdrawalResource extends JsonResource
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
            'withdrawal_number' => $this->withdrawal_number,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'bank_account' => $this->when($this->relationLoaded('courierBank'), function () {
                if (!$this->courierBank) {
                    return null;
                }
                return [
                    'bank_name' => $this->courierBank->bank_name,
                    'account_number' => $this->courierBank->account_number,
                    'account_holder_name' => $this->courierBank->account_holder_name,
                ];
            }),
            'request_date' => $this->request_date->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'disbursement_date' => $this->disbursement_date?->format('Y-m-d'),
            'approval_notes' => $this->approval_notes,
            'bank_reference_number' => $this->bank_reference_number,
        ];
    }
}
