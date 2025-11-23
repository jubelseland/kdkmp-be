<?php

namespace App\Http\Resources\ProgramTabungan;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProgramAccountDetailResource extends JsonResource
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
          fn($obligation) => sprintf('%04d-%02d', $obligation->period_year, $obligation->period_month)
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
      'progress_percentage' => (float) $this->progress_percentage,
      'tenor_months' => $this->tenor_months,
      'monthly_deposit' => (float) $this->monthly_deposit,
      'start_date' => $this->start_date?->format('Y-m-d'),
      'end_date' => $this->end_date?->format('Y-m-d'),
      'statistics' => [
        'paid_obligations' => $this->paid_obligations_count,
        'total_obligations' => $this->total_obligations_count,
        'next_installment_number' => $currentObligation?->installment_number,
      ],
      'program_package' => $this->when($this->relationLoaded('programPackage') && $this->programPackage, [
        'id' => $this->programPackage->id,
        'name' => $this->programPackage->name,
        'description' => $this->programPackage->description,
        'program_type' => $this->when(
          $this->programPackage->relationLoaded('programType') && $this->programPackage->programType,
          [
            'id' => $this->programPackage->programType->id,
            'code' => $this->programPackage->programType->code,
            'name' => $this->programPackage->programType->name,
            'icon' => $this->programPackage->programType->icon,
          ]
        ),
        'partner' => $this->when(
          $this->programPackage->relationLoaded('partner') && $this->programPackage->partner,
          [
            'id' => $this->programPackage->partner->id,
            'name' => $this->programPackage->partner->name,
            'phone' => $this->programPackage->partner->phone,
            'email' => $this->programPackage->partner->email,
          ]
        ),
      ]),
      'variant' => $this->when($this->relationLoaded('programPackageVariant') && $this->programPackageVariant, [
        'id' => $this->programPackageVariant->id,
        'name' => $this->programPackageVariant->name,
        'price' => (float) $this->programPackageVariant->price,
      ]),
      'current_obligation' => $this->when($currentObligation, [
        'id' => $currentObligation->id,
        'installment_number' => $currentObligation->installment_number,
        'period_label' => $currentObligation->period_label,
        'obligated_amount' => (float) $currentObligation->obligated_amount,
        'remaining_amount' => (float) $currentObligation->remaining_amount,
        'due_date' => $currentObligation->due_date?->format('Y-m-d'),
        'status' => $currentObligation->status,
      ]),
      'recent_transactions' => $recentTransactions,
      'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
    ];
  }
}
