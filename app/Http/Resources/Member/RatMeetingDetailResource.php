<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use Illuminate\Http\Request;

/**
 * @mixin RatMeeting
 */
class RatMeetingDetailResource extends RatMeetingListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ratified = $this->isRatified();

        return [
            ...parent::toArray($request),
            'online_url' => $this->online_url,
            'notes' => $this->notes,
            'session_number' => $this->session_number,
            'quorum_percentage' => (float) $this->activeQuorumPercentage(),
            'started_at' => $this->started_at?->toISOString(),
            'ratified_at' => $this->ratified_at?->toISOString(),
            'cancellation_reason' => $this->cancellation_reason,
            'adjournment_reason' => $this->adjournment_reason,
            'documents' => [
                'board_report' => $this->board_report_path !== null,
                'supervisor_report' => $this->supervisor_report_path !== null,
                'work_plan' => $this->work_plan_path !== null,
            ],
            'materials' => $this->materials->map(fn ($material): array => [
                'id' => $material->id,
                'material_type' => $material->material_type,
                'title' => $material->title,
                'captured_at' => $material->captured_at?->toISOString(),
            ])->values()->all(),
            'agenda' => $this->agendaItems->map(fn (RatAgendaItem $item): array => [
                'id' => $item->id,
                'order' => $item->order,
                'title' => $item->title,
                'description' => $item->description,
                'requires_decision' => $item->requires_decision,
                'is_special_decision' => $item->is_special_decision,
                'voting_open' => $item->isVotingOpen(),
                'has_voted' => $item->voteReceipts->isNotEmpty(),
                // Hasil keputusan baru terbuka bagi anggota setelah rapat disahkan.
                'result' => $ratified ? $item->result : null,
                'result_label' => $ratified ? $item->resultLabel() : null,
                'votes_for' => $ratified ? $item->votes_for : null,
                'votes_against' => $ratified ? $item->votes_against : null,
                'votes_abstain' => $ratified ? $item->votes_abstain : null,
            ])->values()->all(),
        ];
    }
}
