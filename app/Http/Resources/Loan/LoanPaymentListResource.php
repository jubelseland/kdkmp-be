<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\LoanPayment;
use Illuminate\Http\Request;

/**
 * @mixin LoanPayment
 */
class LoanPaymentListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_number' => $this->reference_number,
            'amount' => (float) $this->amount,
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
            ]),
            'transfer_proof' => $this->transfer_proof,
            'status' => $this->status,
            'payment_date' => $this->payment_date?->format('Y-m-d'),
            'schedule' => $this->whenLoaded('loanSchedule', fn () => $this->loanSchedule ? [
                'id' => $this->loanSchedule->id,
                'installment_number' => $this->loanSchedule->installment_number,
                'due_date' => $this->loanSchedule->due_date?->format('Y-m-d'),
                'total_amount' => (float) $this->loanSchedule->total_amount,
            ] : null),
            'processed_by' => $this->whenLoaded('processedBy', fn () => $this->processedBy ? [
                'id' => $this->processedBy->id,
                'name' => $this->processedBy->name,
            ] : null),
            'processed_at' => $this->processed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
