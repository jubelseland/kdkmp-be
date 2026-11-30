<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramAccount;
use Illuminate\Http\Request;

/**
 * @mixin ProgramAccount
 */
class ProgramAccountResource extends ApiJsonResource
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
            'program_package' => $this->when(
                $this->relationLoaded('programPackage') && $this->programPackage,
                function () {
                    $package = $this->programPackage;
                    if (! $package) {
                        return null;
                    }

                    return [
                        'id' => $package->id,
                        'name' => $package->name,
                        'program_type' => $this->when(
                            $package->relationLoaded('programType') && $package->programType,
                            function () use ($package) {
                                $type = $package->programType;

                                return $type ? [
                                    'id' => $type->id,
                                    'code' => $type->code,
                                    'name' => $type->name,
                                    'icon' => $type->icon,
                                ] : null;
                            }
                        ),
                    ];
                }
            ),
            'variant' => $this->when(
                $this->relationLoaded('programPackageVariant') && $this->programPackageVariant,
                function () {
                    $variant = $this->programPackageVariant;

                    return $variant ? [
                        'id' => $variant->id,
                        'name' => $variant->name,
                        'price' => (float) $variant->price,
                    ] : null;
                }
            ),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
