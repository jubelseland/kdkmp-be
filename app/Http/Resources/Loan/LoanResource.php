<?php

namespace App\Http\Resources\Loan;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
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
            'loan_number' => $this->loan_number,
            'amount' => (float) $this->amount,
            'interest_rate' => (float) $this->interest_rate,
            'admin_fee' => (float) $this->admin_fee,
            'provision_fee' => (float) $this->provision_fee,
            'other_fee' => (float) $this->other_fee,
            'term_months' => $this->term_months,
            'monthly_installment' => (float) $this->monthly_installment,
            'total_loan_amount' => (float) $this->total_loan_amount,
            'status' => $this->status,
            'application_date' => $this->application_date?->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'disbursement_date' => $this->disbursement_date?->format('Y-m-d'),
            'collateral_description' => $this->collateral_description,
            'collateral_file' => $this->collateral_file,
            'purpose' => $this->purpose,
            'notes' => $this->notes,
            'loan_type' => $this->when($this->relationLoaded('loanType'), [
                'id' => $this->loanType->id,
                'name' => $this->loanType->name,
                'code' => $this->loanType->code,
                'interest_rate' => (float) $this->loanType->interest_rate,
            ]),
            'member' => $this->when($this->relationLoaded('member'), [
                'id' => $this->member->id,
                'member_number' => $this->member->member_number,
                'full_name' => $this->member->full_name,
            ]),
            'member_bank_account' => $this->when($this->relationLoaded('memberBankAccount'), [
                'id' => $this->memberBankAccount->id,
                'bank_name' => $this->memberBankAccount->bank_name,
                'account_number' => $this->memberBankAccount->account_number,
                'account_holder_name' => $this->memberBankAccount->account_holder_name,
            ]),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
