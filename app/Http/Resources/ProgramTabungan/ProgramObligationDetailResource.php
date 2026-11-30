<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramObligation;
use Illuminate\Http\Request;

/**
 * @mixin ProgramObligation
 */
class ProgramObligationDetailResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'installment_number' => $this->installment_number,
            'period_label' => $this->period_label,
            'period_year' => $this->period_year,
            'period_month' => $this->period_month,
            'obligated_amount' => (float) $this->obligated_amount,
            'paid_amount' => (float) $this->paid_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'due_date' => $this->due_date?->format('Y-m-d'),
            'status' => $this->status,
            'is_overdue' => $this->isOverdue(),
            'paid_off_date' => $this->paid_off_date?->format('Y-m-d'),
            'transactions' => $this->whenLoaded('programTransactions', function () {
                return $this->programTransactions->map(function ($transaction) {
                    return [
                        'id' => $transaction->id,
                        'reference_number' => $transaction->reference_number,
                        'amount' => (float) $transaction->amount,
                        'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                        'confirmation_status' => $transaction->confirmation_status,
                    ];
                });
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
