<?php

namespace App\Services\Pimpinan;

use App\Enums\Affiliation;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringStatus;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFindingSubmission;
use App\Models\User;
use App\Notifications\Monitoring\FollowUpDueSoon;
use App\Notifications\Monitoring\FollowUpSubmissionReceived;
use App\Notifications\Monitoring\FollowUpSubmissionReviewed;
use App\Notifications\Monitoring\MonitoringResultPublished;
use App\Support\PermissionTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Notifikasi monitoring dua arah (tahap 4): koperasi ⇄ pembina/dinas.
 */
class MonitoringNotificationService
{
    /**
     * Hari sebelum batas tindak lanjut untuk pengingat ke koperasi.
     *
     * @var list<int>
     */
    public const REMINDER_DAYS = [14, 3];

    /**
     * Dipanggil setelah dinas menyimpan monitoring. Kirim bila hasil kunjungan baru terbit
     * atau ada rekomendasi baru yang ditambahkan.
     *
     * @param  list<int>  $previousFindingIds
     */
    public function monitoringSaved(CooperativeMonitoring $monitoring, bool $wasVisited, array $previousFindingIds): void
    {
        if ($monitoring->status !== MonitoringStatus::Sudah) {
            return;
        }

        $newFindings = $monitoring->findings()
            ->where('status', FollowUpStatus::Open->value)
            ->when(
                $wasVisited,
                fn (Builder $query) => $query->whereNotIn('id', $previousFindingIds),
            )
            ->count();

        if ($newFindings === 0) {
            return;
        }

        $monitoring->loadMissing(['reportingPeriod', 'cooperative']);

        Notification::send(
            $this->cooperativeRecipients($monitoring->cooperative),
            new MonitoringResultPublished($monitoring, $newFindings, isFirstPublication: ! $wasVisited),
        );
    }

    public function submissionCreated(CooperativeMonitoringFindingSubmission $submission): void
    {
        $submission->loadMissing('finding.monitoring.cooperative');

        Notification::send($this->reviewerRecipients(), new FollowUpSubmissionReceived($submission));
    }

    public function submissionReviewed(CooperativeMonitoringFindingSubmission $submission): void
    {
        $submission->loadMissing('finding.monitoring.cooperative');
        $cooperative = $submission->finding?->monitoring?->cooperative;

        if ($cooperative === null) {
            return;
        }

        Notification::send($this->cooperativeRecipients($cooperative), new FollowUpSubmissionReviewed($submission));
    }

    /**
     * Pengingat batas tindak lanjut (dijalankan harian). Satu notifikasi per monitoring per hari pengingat.
     *
     * @return int Jumlah monitoring yang diingatkan
     */
    public function sendDueReminders(?Carbon $today = null): int
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $sent = 0;

        foreach (self::REMINDER_DAYS as $daysLeft) {
            $monitorings = CooperativeMonitoring::query()
                ->with(['reportingPeriod', 'cooperative'])
                ->where('status', MonitoringStatus::Sudah->value)
                ->whereOnDate('follow_up_due_at', $today->copy()->addDays($daysLeft)->toDateString())
                ->withCount([
                    'findings as awaiting_follow_up_count' => fn (Builder $query) => $query
                        ->where('cooperative_monitoring_findings.status', FollowUpStatus::Open->value)
                        ->whereDoesntHave('submissions', fn (Builder $submissionQuery) => $submissionQuery
                            ->where('status', FollowUpSubmissionStatus::Pending->value)),
                ])
                ->get()
                ->filter(fn (CooperativeMonitoring $monitoring): bool => $monitoring->awaiting_follow_up_count > 0);

            foreach ($monitorings as $monitoring) {
                Notification::send(
                    $this->cooperativeRecipients($monitoring->cooperative),
                    new FollowUpDueSoon($monitoring, (int) $monitoring->awaiting_follow_up_count, $daysLeft),
                );

                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Akun koperasi aktif yang role-nya boleh melihat hasil monitoring.
     *
     * @return Collection<int, User>
     */
    public function cooperativeRecipients(Cooperative $cooperative): Collection
    {
        return $this->withPermission(
            User::query()
                ->where('cooperative_id', $cooperative->id)
                ->where('affiliation', Affiliation::Cooperative->value)
                ->where('status', User::STATUS_APPROVED),
            'View:CooperativeMonitoring',
            (int) $cooperative->id,
        );
    }

    /**
     * Akun dinas aktif yang berwenang memverifikasi bukti (mis. role pembina).
     *
     * @return Collection<int, User>
     */
    public function reviewerRecipients(): Collection
    {
        return $this->withPermission(
            User::query()
                ->where('affiliation', Affiliation::Dinas->value)
                ->where('status', User::STATUS_APPROVED),
            'Update:CooperativeMonitoring',
            PermissionTeam::GLOBAL_ID,
        );
    }

    /**
     * Permission Shield bersifat per team (koperasi), jadi dicek di konteks team yang tepat lalu dikembalikan.
     *
     * @param  Builder<User>  $query
     * @return Collection<int, User>
     */
    private function withPermission(Builder $query, string $permission, int $teamId): Collection
    {
        $previousTeamId = getPermissionsTeamId();
        PermissionTeam::activate($teamId);

        try {
            return $query->get()
                ->filter(fn (User $user): bool => $user->can($permission))
                ->values();
        } finally {
            PermissionTeam::activate($previousTeamId === null || $previousTeamId === '' ? null : (int) $previousTeamId);
        }
    }
}
