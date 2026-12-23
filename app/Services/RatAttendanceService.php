<?php

namespace App\Services;

use App\Enums\RatMeetingMode;
use App\Enums\RatMeetingStatus;
use App\Models\Member;
use App\Models\RatMeeting;
use App\Models\RatMeetingAttendee;
use App\Models\RatVoteReceipt;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Undangan, daftar hadir, kuorum, serta mulai dan tunda rapat anggota.
 */
class RatAttendanceService
{
    /**
     * Susun daftar anggota yang berhak hadir: anggota aktif koperasi saat daftar disusun.
     * Anggota yang sudah ada di daftar tidak disentuh, sehingga aman dijalankan ulang.
     *
     * @return int jumlah anggota yang baru ditambahkan
     */
    public function inviteEligibleMembers(RatMeeting $meeting): int
    {
        $existing = $meeting->attendees()->pluck('member_id')->all();

        $rows = Member::query()
            ->where('cooperative_id', $meeting->cooperative_id)
            ->where('membership_status', 'active')
            ->whereNotIn('id', $existing)
            ->orderBy('member_number')
            ->get(['id', 'member_number', 'full_name'])
            ->map(fn (Member $member): array => [
                'rat_meeting_id' => $meeting->id,
                'member_id' => $member->id,
                'member_number' => $member->member_number,
                'member_name' => $member->full_name ?? '-',
                'status' => RatMeetingAttendee::STATUS_INVITED,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach ($rows->chunk(500) as $chunk) {
            RatMeetingAttendee::insert($chunk->values()->all());
        }

        return $rows->count();
    }

    /**
     * @throws \Exception
     */
    public function checkIn(RatMeetingAttendee $attendee, ?RatMeetingMode $mode = null, ?int $checkedInBy = null): RatMeetingAttendee
    {
        $meeting = $attendee->loadMissing('meeting')->meeting;
        $this->assertAttendanceOpen($meeting);

        $mode ??= match ($meeting->mode) {
            RatMeetingMode::Online => RatMeetingMode::Online,
            default => RatMeetingMode::InPerson,
        };

        if ($meeting->mode !== RatMeetingMode::Hybrid && $mode !== $meeting->mode) {
            throw new \Exception("Rapat ini dilaksanakan secara {$meeting->mode->getLabel()}; kehadiran {$mode->getLabel()} tidak dapat dicatat.");
        }

        $attendee->update([
            'status' => RatMeetingAttendee::STATUS_PRESENT,
            'attendance_mode' => $mode,
            'checked_in_at' => $attendee->checked_in_at ?? now(),
            'checked_in_by' => $checkedInBy,
        ]);

        return $attendee->refresh();
    }

    /**
     * Konfirmasi rencana hadir oleh anggota; hanya selama rapat sudah diumumkan dan belum dimulai.
     *
     * @throws \Exception
     */
    public function respond(RatMeetingAttendee $attendee, bool $attending): RatMeetingAttendee
    {
        $meeting = $attendee->loadMissing('meeting')->meeting;

        if ($meeting->status !== RatMeetingStatus::Announced) {
            throw new \Exception('Konfirmasi kehadiran hanya dapat diberikan sebelum rapat dimulai.');
        }

        $attendee->update([
            'rsvp' => $attending ? RatMeetingAttendee::RSVP_ATTENDING : RatMeetingAttendee::RSVP_NOT_ATTENDING,
            'rsvp_at' => now(),
        ]);

        return $attendee->refresh();
    }

    /**
     * Check-in mandiri oleh anggota: hanya untuk rapat daring atau hibrida yang sedang berlangsung.
     *
     * @throws \Exception
     */
    public function selfCheckIn(RatMeetingAttendee $attendee): RatMeetingAttendee
    {
        $meeting = $attendee->loadMissing('meeting')->meeting;

        if ($meeting->mode === RatMeetingMode::InPerson) {
            throw new \Exception('Rapat ini dilaksanakan tatap muka; kehadiran dicatat oleh pengurus di lokasi rapat.');
        }

        if ($meeting->status !== RatMeetingStatus::InProgress) {
            throw new \Exception('Check-in hanya dapat dilakukan saat rapat berlangsung.');
        }

        if ($attendee->isPresent()) {
            return $attendee;
        }

        return $this->checkIn($attendee, RatMeetingMode::Online);
    }

    /**
     * @throws \Exception
     */
    public function undoCheckIn(RatMeetingAttendee $attendee): RatMeetingAttendee
    {
        $this->assertAttendanceOpen($attendee->loadMissing('meeting')->meeting);

        if (RatVoteReceipt::query()->where('rat_meeting_attendee_id', $attendee->id)->exists()) {
            throw new \Exception('Kehadiran tidak dapat dibatalkan karena peserta sudah memberikan suara.');
        }

        $attendee->update([
            'status' => RatMeetingAttendee::STATUS_INVITED,
            'attendance_mode' => null,
            'checked_in_at' => null,
            'checked_in_by' => null,
        ]);

        return $attendee->refresh();
    }

    /**
     * Ringkasan kuorum sesi yang berjalan. Kuorum tercapai bila yang hadir lebih dari ambang persentase
     * anggota berhak; rapat lanjutan tanpa batas minimum cukup dihadiri satu anggota.
     *
     * @return array{eligible: int, present: int, in_person: int, online: int, percentage: ?float, required: int, reached: bool, session: int}
     */
    public function quorum(RatMeeting $meeting): array
    {
        $counts = $meeting->attendees()
            ->selectRaw('COUNT(*) as eligible')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as present', [RatMeetingAttendee::STATUS_PRESENT])
            ->selectRaw('SUM(CASE WHEN status = ? AND attendance_mode = ? THEN 1 ELSE 0 END) as online', [RatMeetingAttendee::STATUS_PRESENT, RatMeetingMode::Online->value])
            ->first();

        $eligible = (int) $counts->eligible;
        $present = (int) $counts->present;
        $online = (int) $counts->online;
        $percentage = $meeting->activeQuorumPercentage();

        $required = $percentage === null || $percentage <= 0
            ? 1
            : (int) floor($eligible * $percentage / 100) + 1;

        return [
            'eligible' => $eligible,
            'present' => $present,
            'in_person' => $present - $online,
            'online' => $online,
            'percentage' => $percentage,
            'required' => min($required, max($eligible, 1)),
            'reached' => $eligible > 0 && $present >= min($required, $eligible),
            'session' => (int) $meeting->session_number,
        ];
    }

    /**
     * @throws \Exception
     */
    public function start(RatMeeting $meeting, ?int $startedBy = null): RatMeeting
    {
        if ($meeting->status !== RatMeetingStatus::Announced) {
            throw new \Exception('Hanya rapat yang sudah diumumkan yang dapat dimulai.');
        }

        $quorum = $this->quorum($meeting);

        if (! $quorum['reached']) {
            throw new \Exception("Kuorum belum tercapai: hadir {$quorum['present']} dari {$quorum['eligible']} anggota, dibutuhkan {$quorum['required']}. Tunda rapat bila kuorum tidak dapat dipenuhi.");
        }

        $meeting->update([
            'status' => RatMeetingStatus::InProgress,
            'started_at' => now(),
            'started_by' => $startedBy,
        ]);

        return $meeting->refresh();
    }

    /**
     * Tunda rapat yang kuorumnya tidak tercapai. Kehadiran sesi ini dicatat lalu dikosongkan, dan rapat
     * lanjutan memakai ambang kuorum rapat lanjutan.
     *
     * @throws \Exception
     */
    public function adjourn(RatMeeting $meeting, CarbonInterface $rescheduledAt, string $reason): RatMeeting
    {
        if ($meeting->status !== RatMeetingStatus::Announced) {
            throw new \Exception('Hanya rapat yang sudah diumumkan dan belum dimulai yang dapat ditunda.');
        }

        $quorum = $this->quorum($meeting);

        if ($quorum['reached']) {
            throw new \Exception('Kuorum sudah tercapai; rapat dapat dimulai dan tidak perlu ditunda.');
        }

        if ($rescheduledAt->lessThanOrEqualTo($meeting->scheduled_at)) {
            throw new \Exception('Jadwal rapat lanjutan harus setelah jadwal rapat sebelumnya.');
        }

        return DB::transaction(function () use ($meeting, $rescheduledAt, $reason, $quorum): RatMeeting {
            $meeting->update([
                'first_session_scheduled_at' => $meeting->first_session_scheduled_at ?? $meeting->scheduled_at,
                'first_session_present_count' => $meeting->first_session_present_count ?? $quorum['present'],
                'scheduled_at' => $rescheduledAt,
                'session_number' => $meeting->session_number + 1,
                'adjourned_at' => now(),
                'adjournment_reason' => $reason,
            ]);

            $meeting->attendees()->update([
                'status' => RatMeetingAttendee::STATUS_INVITED,
                'attendance_mode' => null,
                'checked_in_at' => null,
                'checked_in_by' => null,
            ]);

            return $meeting->refresh();
        });
    }

    /**
     * @throws \Exception
     */
    protected function assertAttendanceOpen(RatMeeting $meeting): void
    {
        if (! in_array($meeting->status, [RatMeetingStatus::Announced, RatMeetingStatus::InProgress], true)) {
            throw new \Exception("Kehadiran tidak dapat dicatat pada rapat berstatus {$meeting->status->getLabel()}.");
        }
    }
}
