<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Enums\RatMeetingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Member\RatMeetingDetailResource;
use App\Http\Resources\Member\RatMeetingListResource;
use App\Models\Member;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Models\RatMeetingAttendee;
use App\Services\RatAttendanceService;
use App\Services\RatVotingService;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * e-RAT anggota: undangan, bahan rapat, konfirmasi hadir, dan check-in mandiri.
 */
class RatMeetingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly RatAttendanceService $attendance,
        private readonly RatVotingService $voting,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $member = $this->member($request);
            $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

            $meetings = $this->invitedMeetings($member)
                ->with(['attendees' => fn ($query) => $query->where('member_id', $member->id)])
                ->orderByDesc('scheduled_at')
                ->paginate($perPage);

            return $this->paginatedSuccessResponse(
                ['meetings' => RatMeetingListResource::collection($meetings)],
                $meetings,
                'Daftar rapat anggota berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar rapat anggota', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $this->member($request);
            $meeting = $this->findMeeting($member, $id, withDetail: true);

            if (! $meeting) {
                return $this->notFoundResponse('Rapat anggota tidak ditemukan', 'rat.not_found');
            }

            return $this->resourceResponse(new RatMeetingDetailResource($meeting), 'Detail rapat anggota berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rapat anggota', $e);
        }
    }

    public function material(Request $request, int $id, int $materialId): JsonResponse
    {
        try {
            $meeting = $this->findMeeting($this->member($request), $id);

            if (! $meeting) {
                return $this->notFoundResponse('Rapat anggota tidak ditemukan', 'rat.not_found');
            }

            $material = $meeting->materials()->find($materialId);

            if (! $material) {
                return $this->notFoundResponse('Bahan rapat tidak ditemukan', 'rat.material_not_found');
            }

            return $this->successResponse([
                'id' => $material->id,
                'material_type' => $material->material_type,
                'title' => $material->title,
                'captured_at' => $material->captured_at?->toISOString(),
                'payload' => $material->payload,
            ], 'Bahan rapat berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil bahan rapat', $e);
        }
    }

    /**
     * Unduh dokumen laporan rapat (PDF) yang diunggah pengurus.
     */
    public function document(Request $request, int $id, string $type): JsonResponse|Response
    {
        try {
            $column = [
                'board_report' => 'board_report_path',
                'supervisor_report' => 'supervisor_report_path',
                'work_plan' => 'work_plan_path',
            ][$type] ?? null;

            $meeting = $this->findMeeting($this->member($request), $id);

            if (! $meeting) {
                return $this->notFoundResponse('Rapat anggota tidak ditemukan', 'rat.not_found');
            }

            $path = $column ? $meeting->{$column} : null;
            $disk = Storage::disk('s3-proxy');

            if (! $path || ! $disk->exists($path)) {
                return $this->notFoundResponse('Dokumen rapat tidak tersedia', 'rat.document_not_found');
            }

            return response($disk->get($path), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$type.'-rat-'.$meeting->fiscal_year.'.pdf"',
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil dokumen rapat', $e);
        }
    }

    public function rsvp(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['attending' => ['required', 'boolean']]);

        return $this->mutateAttendance($request, $id, 'Konfirmasi kehadiran disimpan', fn (RatMeetingAttendee $attendee) => $this->attendance->respond($attendee, (bool) $validated['attending']));
    }

    public function checkIn(Request $request, int $id): JsonResponse
    {
        return $this->mutateAttendance($request, $id, 'Kehadiran Anda tercatat', fn (RatMeetingAttendee $attendee) => $this->attendance->selfCheckIn($attendee));
    }

    public function vote(Request $request, int $id, int $agendaId): JsonResponse
    {
        $validated = $request->validate([
            'choice' => ['required', 'string', Rule::in([RatAgendaItem::CHOICE_FOR, RatAgendaItem::CHOICE_AGAINST, RatAgendaItem::CHOICE_ABSTAIN])],
        ]);

        try {
            $member = $this->member($request);
            $meeting = $this->findMeeting($member, $id);
            $attendee = $meeting?->attendees()->where('member_id', $member->id)->first();
            $item = $meeting?->agendaItems()->find($agendaId);

            if (! $meeting || ! $attendee || ! $item) {
                return $this->notFoundResponse('Mata acara tidak ditemukan', 'rat.not_found');
            }

            try {
                $this->voting->castVote($item, $attendee, $validated['choice']);
            } catch (\Exception $exception) {
                return $this->unprocessableResponse($exception->getMessage(), null, 'rat.not_allowed');
            }

            return $this->successResponse(['agenda_item_id' => $item->id, 'has_voted' => true], 'Suara Anda tercatat');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mencatat suara', $e);
        }
    }

    /**
     * @param  \Closure(RatMeetingAttendee): RatMeetingAttendee  $mutation
     */
    private function mutateAttendance(Request $request, int $id, string $message, \Closure $mutation): JsonResponse
    {
        try {
            $member = $this->member($request);
            $meeting = $this->findMeeting($member, $id);
            $attendee = $meeting?->attendees()->where('member_id', $member->id)->first();

            if (! $meeting || ! $attendee) {
                return $this->notFoundResponse('Rapat anggota tidak ditemukan', 'rat.not_found');
            }

            try {
                $attendee = $mutation($attendee);
            } catch (\Exception $exception) {
                return $this->unprocessableResponse($exception->getMessage(), null, 'rat.not_allowed');
            }

            return $this->successResponse([
                'rsvp' => $attendee->rsvp,
                'rsvp_at' => $attendee->rsvp_at?->toISOString(),
                'status' => $attendee->status,
                'attendance_mode' => $attendee->attendance_mode?->value,
                'checked_in_at' => $attendee->checked_in_at?->toISOString(),
            ], $message);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memproses kehadiran rapat', $e);
        }
    }

    private function member(Request $request): Member
    {
        return $request->attributes->get('member');
    }

    /**
     * @return Builder<RatMeeting>
     */
    private function invitedMeetings(Member $member): Builder
    {
        return RatMeeting::query()
            ->where('cooperative_id', $member->cooperative_id)
            ->where('status', '!=', RatMeetingStatus::Draft->value)
            ->whereHas('attendees', fn (Builder $query) => $query->where('member_id', $member->id));
    }

    private function findMeeting(Member $member, int $id, bool $withDetail = false): ?RatMeeting
    {
        $query = $this->invitedMeetings($member)->with(['attendees' => fn ($q) => $q->where('member_id', $member->id)]);

        if ($withDetail) {
            $query->with([
                'materials',
                'agendaItems',
                'agendaItems.voteReceipts' => fn ($q) => $q->whereIn(
                    'rat_meeting_attendee_id',
                    RatMeetingAttendee::query()->select('id')->where('member_id', $member->id),
                ),
            ]);
        }

        return $query->find($id);
    }
}
