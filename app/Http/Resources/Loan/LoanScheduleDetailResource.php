<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\LoanSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * @mixin LoanSchedule
 */
class LoanScheduleDetailResource extends ApiJsonResource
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
            'status' => $this->status,
            'paid_amount' => (float) $this->paid_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'amount_due' => $this->amount_due,
            'paid_at' => $this->paid_date?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $payments
     * @return array<int, array<string, mixed>>
     */
    public static function transformPayments(Collection $payments): array
    {
        return $payments->map(fn ($payment) => [
            'id' => $payment->id,
            'payment_number' => $payment->reference_number ?? $payment->payment_number ?? null,
            'amount' => (float) $payment->amount,
            'payment_method' => $payment->relationLoaded('paymentMethod') && $payment->paymentMethod
                ? [
                    'id' => $payment->paymentMethod->id,
                    'name' => $payment->paymentMethod->name,
                ] : null,
            'transfer_proof' => $payment->transfer_proof,
            'confirmation_status' => $payment->status,
            'description' => $payment->notes,
            'payment_date' => $payment->payment_date?->format('Y-m-d'),
            'processed_by' => $payment->relationLoaded('processedBy') && $payment->processedBy
                ? [
                    'id' => $payment->processedBy->id,
                    'name' => $payment->processedBy->name,
                ] : null,
            'processed_at' => $payment->processed_at?->toISOString(),
            'created_at' => $payment->created_at?->toISOString(),
            'updated_at' => $payment->updated_at?->toISOString(),
        ])->values()->all();
    }
}
