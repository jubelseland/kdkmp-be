<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class SavingWithdrawalDetailResource extends ApiJsonResource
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
            'reason' => $this->reason,
            'status' => $this->status,
            'request_date' => $this->request_date?->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'disbursement_date' => $this->disbursement_date?->format('Y-m-d'),
            'approval_notes' => $this->approval_notes,
            'disbursement_method' => $this->disbursement_method,
            'saving_account' => $this->when(
                $this->relationLoaded('savingAccount') && $this->savingAccount,
                [
                    'id' => $this->savingAccount?->id,
                    'account_number' => $this->savingAccount?->account_number,
                    'saving_type' => $this->when(
                        $this->savingAccount?->relationLoaded('savingType') && $this->savingAccount?->savingType,
                        [
                            'id' => $this->savingAccount?->savingType?->id,
                            'name' => $this->savingAccount?->savingType?->name,
                            'code' => $this->savingAccount?->savingType?->code,
                        ]
                    ),
                    'balance' => (float) $this->savingAccount?->balance,
                ]
            ),
            'member_bank_account' => $this->when(
                $this->relationLoaded('memberBankAccount') && $this->memberBankAccount,
                [
                    'id' => $this->memberBankAccount?->id,
                    'bank_name' => $this->memberBankAccount?->bank_name,
                    'account_number' => $this->memberBankAccount?->account_number,
                    'account_holder_name' => $this->memberBankAccount?->account_holder_name,
                ]
            ),
            'approved_by' => $this->when(
                $this->relationLoaded('approvedBy'),
                $this->approvedBy ? [
                    'id' => $this->approvedBy->id,
                    'name' => $this->approvedBy->name,
                ] : null
            ),
            'disbursed_by' => $this->when(
                $this->relationLoaded('disbursedBy'),
                $this->disbursedBy ? [
                    'id' => $this->disbursedBy->id,
                    'name' => $this->disbursedBy->name,
                ] : null
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
