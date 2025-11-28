<?php

namespace App\Http\Resources\ProgramTabungan;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProgramAccountResource extends JsonResource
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
      'program_package' => $this->when($this->relationLoaded('programPackage') && $this->programPackage, [
        'id' => $this->programPackage->id,
        'name' => $this->programPackage->name,
        'program_type' => $this->when(
          $this->programPackage->relationLoaded('programType') && $this->programPackage->programType,
          [
            'id' => $this->programPackage->programType->id,
            'code' => $this->programPackage->programType->code,
            'name' => $this->programPackage->programType->name,
            'icon' => $this->programPackage->programType->icon,
          ]
        ),
      ]),
      'variant' => $this->when($this->relationLoaded('programPackageVariant') && $this->programPackageVariant, [
        'id' => $this->programPackageVariant->id,
        'name' => $this->programPackageVariant->name,
        'price' => (float) $this->programPackageVariant->price,
      ]),
      'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
    ];
  }
}
