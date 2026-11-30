<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use App\Models\MemberResignation;
use Illuminate\Http\Request;

/**
 * @mixin MemberResignation
 */
class MemberResignationDetailResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'resignation_number' => $this->resignation_number,
            'reason' => $this->reason,
            'status' => $this->status,
            'request_date' => $this->request_date?->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'approval_notes' => $this->approval_notes,
            'resign_date' => $this->resign_date?->format('Y-m-d'),
            'approved_by' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy ? [
                'id' => $this->approvedBy->id,
                'name' => $this->approvedBy->name,
            ] : null),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'member_number' => $this->member->member_number,
                'full_name' => $this->member->full_name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
