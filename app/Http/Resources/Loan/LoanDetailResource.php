<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\Loan;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin Loan
 */
class LoanDetailResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'loan_number' => $this->loan_number,
            'loan_type' => $this->whenLoaded('loanType', fn () => [
                'id' => $this->loanType->id,
                'name' => $this->loanType->name,
                'code' => $this->loanType->code,
                'description' => $this->loanType->description,
            ]),
            'amount' => (float) $this->amount,
            'requested_amount' => (float) ($this->requested_amount ?? $this->amount),
            'term_months' => $this->term_months,
            'interest_rate' => round((float) $this->interest_rate / 100, 4),
            'admin_fee' => (float) $this->admin_fee,
            'total_loan_amount' => (float) $this->total_loan_amount,
            'purpose' => $this->purpose,
            'member_bank_account' => $this->whenLoaded('memberBankAccount', fn () => $this->memberBankAccount ? [
                'id' => $this->memberBankAccount->id,
                'bank_name' => $this->memberBankAccount->bank_name,
                'account_number' => $this->memberBankAccount->account_number,
                'account_holder_name' => $this->memberBankAccount->account_holder_name,
            ] : null),
            'status' => $this->status,
            'application_date' => $this->application_date?->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'disbursement_date' => $this->disbursement_date?->format('Y-m-d'),
            'notes' => $this->notes,
            'collateral_file' => $this->collateral_file
                ? array_map(fn ($file) => [
                    'filename' => basename($file),
                    'url' => MediaUrl::fromKey($file),
                    'path' => $file,
                ], $this->collateral_file)
                : null,
            'loan_schedules' => $this->whenLoaded('loanSchedules', fn () => $this->loanSchedules->map(fn ($schedule) => [
                'id' => $schedule->id,
                'installment_number' => $schedule->installment_number,
                'due_date' => $schedule->due_date?->format('Y-m-d'),
                'principal_amount' => (float) $schedule->principal_amount,
                'interest_amount' => (float) $schedule->interest_amount,
                'total_amount' => (float) $schedule->total_amount,
                'status' => $schedule->status,
                'paid_at' => $schedule->paid_date?->toISOString(),
            ])),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
