<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramAccount;
use Illuminate\Http\Request;

/**
 * @mixin ProgramAccount
 */
class ProgramAccountDetailResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currentObligation = $this->whenLoaded('programObligations', function () {
            return $this->programObligations
                ->whereIn('status', ['pending', 'overdue'])
                ->sortBy(
                    fn ($obligation) => sprintf('%04d-%02d', $obligation->period_year, $obligation->period_month)
                )
                ->first();
        });

        $recentTransactions = $this->whenLoaded('programTransactions', function () {
            return $this->programTransactions->take(5)->map(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'reference_number' => $transaction->reference_number,
                    'transaction_type' => $transaction->transaction_type,
                    'amount' => (float) $transaction->amount,
                    'confirmation_status' => $transaction->confirmation_status,
                    'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                ];
            });
        });

        return [
            'id' => $this->id,
            'account_number' => $this->account_number,
            'status' => $this->status,
            'target_amount' => (float) $this->target_amount,
            'balance' => (float) $this->balance,
            'remaining_amount' => (float) $this->remaining_amount,
            'progress_percentage' => round((float) $this->progress_percentage, 2),
            'tenor_months' => $this->tenor_months,
            'monthly_deposit' => (float) $this->monthly_deposit,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'statistics' => [
                'paid_obligations' => $this->paid_obligations_count,
                'total_obligations' => $this->total_obligations_count,
                'next_installment_number' => $currentObligation?->installment_number,
            ],
            'program_package' => $this->when(
                $this->relationLoaded('programPackage') && $this->programPackage !== null,
                function () {
                    $package = $this->programPackage;

                    return [
                        'id' => $package->id,
                        'name' => $package->name,
                        'description' => $package->description,
                        'program_type' => $this->when(
                            $package->relationLoaded('programType') && $package->programType !== null,
                            fn () => [
                                'id' => $package->programType->id,
                                'code' => $package->programType->code,
                                'name' => $package->programType->name,
                                'icon' => $package->programType->icon,
                            ]
                        ),
                        'partner' => $this->when(
                            $package->relationLoaded('partner') && $package->partner !== null,
                            fn () => [
                                'id' => $package->partner->id,
                                'name' => $package->partner->name,
                                'phone' => $package->partner->phone,
                                'email' => $package->partner->email,
                            ]
                        ),
                    ];
                }
            ),
            'variant' => $this->when(
                $this->relationLoaded('programPackageVariant') && $this->programPackageVariant !== null,
                function () {
                    return [
                        'id' => $this->programPackageVariant->id,
                        'name' => $this->programPackageVariant->name,
                        'price' => (float) $this->programPackageVariant->price,
                    ];
                }
            ),
            'current_obligation' => $this->when($currentObligation !== null, function () use ($currentObligation) {
                return [
                    'id' => $currentObligation->id,
                    'installment_number' => $currentObligation->installment_number,
                    'period_label' => $currentObligation->period_label,
                    'obligated_amount' => (float) $currentObligation->obligated_amount,
                    'remaining_amount' => (float) $currentObligation->remaining_amount,
                    'due_date' => $currentObligation->due_date?->format('Y-m-d'),
                    'status' => $currentObligation->status,
                ];
            }),
            'recent_transactions' => $recentTransactions,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
