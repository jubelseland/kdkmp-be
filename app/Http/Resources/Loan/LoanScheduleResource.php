<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\LoanSchedule;
use Illuminate\Http\Request;

/**
 * @mixin LoanSchedule
 */
class LoanScheduleResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'installment_number' => $this->installment_number,
            'due_date' => $this->due_date?->format('Y-m-d'),
            'principal_amount' => (float) $this->principal_amount,
            'interest_amount' => (float) $this->interest_amount,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'amount_due' => $this->amount_due,
            'status' => $this->status,
            'paid_date' => $this->paid_date?->format('Y-m-d'),
            'penalty_fee' => (float) ($this->penalty_fee ?? 0),
            'penalty_paid' => (float) ($this->penalty_paid ?? 0),
            'penalty_remaining' => (float) ($this->penalty_remaining ?? 0),
            'loan' => $this->whenLoaded('loan', fn () => [
                'id' => $this->loan->id,
                'loan_number' => $this->loan->loan_number,
                'amount' => (float) $this->loan->amount,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
