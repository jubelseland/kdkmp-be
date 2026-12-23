<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use App\Models\RatMeeting;
use Illuminate\Http\Request;

/**
 * @mixin RatMeeting
 */
class RatMeetingListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'meeting_type' => $this->meeting_type->value,
            'meeting_type_label' => $this->meeting_type->getLabel(),
            'fiscal_year' => $this->fiscal_year,
            'mode' => $this->mode->value,
            'mode_label' => $this->mode->getLabel(),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'location' => $this->location,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'my_attendance' => $this->myAttendance(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function myAttendance(): ?array
    {
        $attendee = $this->attendees->first();

        if (! $attendee) {
            return null;
        }

        return [
            'rsvp' => $attendee->rsvp,
            'rsvp_at' => $attendee->rsvp_at?->toISOString(),
            'status' => $attendee->status,
            'attendance_mode' => $attendee->attendance_mode?->value,
            'checked_in_at' => $attendee->checked_in_at?->toISOString(),
        ];
    }
}
