<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Support\SavingPeriodFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * @mixin SavingObligation
 */
class SavingObligationDetailResource extends ApiJsonResource
{
    /**
     * @param  Collection<int, SavingTransaction>|null  $transactions
     */
    public function __construct($resource, private readonly ?Collection $transactions = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'period_year' => $this->period_year,
            'period_month' => $this->period_month,
            'period_display' => SavingPeriodFormatter::format((int) $this->period_year, (int) $this->period_month),
            'obligated_amount' => (float) $this->obligated_amount,
            'paid_amount' => (float) $this->paid_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'status' => $this->status,
            'paid_off_date' => $this->paid_off_date?->format('Y-m-d'),
            'saving_type' => $this->whenLoaded('savingType', fn () => [
                'id' => $this->savingType->id,
                'name' => $this->savingType->name,
                'code' => $this->savingType->code,
                'description' => $this->savingType->description,
                'is_mandatory' => $this->savingType->is_mandatory,
                'is_withdrawable' => $this->savingType->is_withdrawable,
            ]),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'member_number' => $this->member->member_number,
                'full_name' => $this->member->full_name,
            ]),
            'transactions' => SavingObligationTransactionResource::collection(
                $this->transactions ?? collect()
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
