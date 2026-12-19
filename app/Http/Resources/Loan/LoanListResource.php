<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\Loan;
use Illuminate\Http\Request;

/**
 * @mixin Loan
 */
class LoanListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'loan_number' => $this->loan_number,
            'amount' => (float) $this->amount,
            'requested_amount' => (float) ($this->requested_amount ?? $this->amount),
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
            /** @var list<string>|null */
            'collateral_file' => $this->collateral_file,
            'purpose' => $this->purpose,
            'notes' => $this->notes,
            'loan_type' => $this->whenLoaded('loanType', fn () => [
                'id' => $this->loanType->id,
                'name' => $this->loanType->name,
                'code' => $this->loanType->code,
                'interest_rate' => (float) $this->loanType->interest_rate,
            ]),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'member_number' => $this->member->member_number,
                'full_name' => $this->member->full_name,
            ]),
            'member_bank_account' => $this->whenLoaded('memberBankAccount', fn () => $this->memberBankAccount ? [
                'id' => $this->memberBankAccount->id,
                'bank_name' => $this->memberBankAccount->bank_name,
                'account_number' => $this->memberBankAccount->account_number,
                'account_holder_name' => $this->memberBankAccount->account_holder_name,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
