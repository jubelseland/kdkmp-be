<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\Loan;
use Illuminate\Http\Request;

/**
 * Ringkasan pinjaman untuk nested response schedules/payments.
 *
 * @mixin Loan
 */
class LoanSummaryResource extends ApiJsonResource
{
    public function __construct($resource, private readonly bool $withMemberAndType = true)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'loan_number' => $this->loan_number,
            'amount' => (float) $this->amount,
            'term_months' => $this->term_months,
            'status' => $this->status,
        ];

        if ($this->withMemberAndType) {
            $data['member'] = $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'name' => $this->member->relationLoaded('user') && $this->member->user
                    ? $this->member->user->name
                    : $this->member->full_name,
                'member_number' => $this->member->member_number,
            ]);
            $data['loan_type'] = $this->whenLoaded('loanType', fn () => [
                'id' => $this->loanType->id,
                'name' => $this->loanType->name,
                'code' => $this->loanType->code,
            ]);
        }

        return $data;
    }
}
