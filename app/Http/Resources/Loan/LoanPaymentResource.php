<?php

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class LoanPaymentResource extends ApiJsonResource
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
            'reference_number' => $this->reference_number,
            'amount' => (float) $this->amount,
            'principal_payment' => (float) $this->principal_payment,
            'interest_payment' => (float) $this->interest_payment,
            'late_fee_payment' => (float) $this->late_fee_payment,
            'payment_date' => $this->payment_date?->format('Y-m-d'),
            'status' => $this->status,
            'notes' => $this->notes,
            'transfer_proof' => $this->transfer_proof,
            'processed_at' => $this->processed_at?->toISOString(),
            'loan' => $this->when($this->relationLoaded('loan'), [
                'id' => $this->loan->id,
                'loan_number' => $this->loan->loan_number,
            ]),
            'loan_schedule' => $this->when($this->relationLoaded('loanSchedule'), [
                'id' => $this->loanSchedule->id,
                'installment_number' => $this->loanSchedule->installment_number,
                'due_date' => $this->loanSchedule->due_date?->format('Y-m-d'),
                'total_amount' => (float) $this->loanSchedule->total_amount,
            ]),
            'payment_method' => $this->when($this->relationLoaded('paymentMethod'), [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
                'type' => $this->paymentMethod->type,
            ]),
            'processed_by' => $this->when($this->relationLoaded('processedBy'), [
                'id' => $this->processedBy->id,
                'name' => $this->processedBy->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
