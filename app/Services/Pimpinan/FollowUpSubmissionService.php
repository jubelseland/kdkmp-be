<?php

namespace App\Services\Pimpinan;

use App\Enums\FollowUpStatus;
use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringStatus;
use App\Models\CooperativeMonitoringFinding;
use App\Models\CooperativeMonitoringFindingSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pengajuan bukti tindak lanjut dari koperasi (monitoring dua arah, tahap 2).
 * Status rekomendasi tetap "open" sampai dinas memverifikasi pengajuan.
 */
class FollowUpSubmissionService
{
    public const PERMISSION = 'Submit:CooperativeMonitoringFinding';

    public function __construct(
        private readonly MonitoringNotificationService $notifications,
    ) {}

    /**
     * Koperasi pemilik, punya permission, rekomendasi masih terbuka, dan tidak ada pengajuan yang menunggu.
     */
    public function canSubmit(User $user, CooperativeMonitoringFinding $finding): bool
    {
        $monitoring = $finding->monitoring;

        return $user->isCooperativeUser()
            && $user->can(self::PERMISSION)
            && $monitoring !== null
            && $monitoring->status === MonitoringStatus::Sudah
            && (int) $user->cooperative_id === (int) $monitoring->cooperative_id
            && $finding->isOpen()
            && ! $finding->hasPendingSubmission();
    }

    /**
     * @param  list<string>  $filePaths
     * @param  array<string, string>  $fileNames  nama asli, keyed by path
     */
    public function submit(
        User $user,
        CooperativeMonitoringFinding $finding,
        array $filePaths,
        array $fileNames,
        string $notes,
    ): CooperativeMonitoringFindingSubmission {
        if (! $this->canSubmit($user, $finding)) {
            throw new InvalidArgumentException('Bukti tindak lanjut tidak dapat diajukan untuk rekomendasi ini.');
        }

        $filePaths = array_values(array_filter($filePaths));

        if ($filePaths === [] || blank($notes)) {
            throw new InvalidArgumentException('File bukti dan keterangan wajib diisi.');
        }

        $submission = DB::transaction(function () use ($user, $finding, $filePaths, $fileNames, $notes): CooperativeMonitoringFindingSubmission {
            CooperativeMonitoringFinding::query()->whereKey($finding->getKey())->lockForUpdate()->first();

            if ($finding->submissions()->where('status', FollowUpSubmissionStatus::Pending->value)->exists()) {
                throw new InvalidArgumentException('Masih ada bukti yang menunggu verifikasi dinas.');
            }

            $submission = $finding->submissions()->create([
                'file_paths' => $filePaths,
                'file_names' => array_intersect_key($fileNames, array_flip($filePaths)),
                'notes' => trim($notes),
                'status' => FollowUpSubmissionStatus::Pending->value,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
            ]);

            $finding->setRelation('latestSubmission', $submission);

            return $submission;
        });

        $this->notifications->submissionCreated($submission);

        return $submission;
    }

    /**
     * Verifikator = akun dinas yang boleh mengubah monitoring (mis. role pembina).
     */
    public function canReview(User $user): bool
    {
        return ! $user->isCooperativeUser() && $user->can('Update:CooperativeMonitoring');
    }

    /**
     * Terima bukti → rekomendasi Selesai. Tanggal selesai = tanggal koperasi mengirim,
     * file bukti pertama dicatat sebagai bukti TL (semua file tetap ada di pengajuan).
     */
    public function accept(User $reviewer, CooperativeMonitoringFindingSubmission $submission, ?string $notes = null): CooperativeMonitoringFindingSubmission
    {
        return $this->review($reviewer, $submission, function (CooperativeMonitoringFindingSubmission $locked) use ($reviewer, $notes): void {
            $locked->update([
                'status' => FollowUpSubmissionStatus::Accepted->value,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => filled($notes) ? trim((string) $notes) : null,
            ]);

            $finding = $locked->finding;
            $firstPath = $locked->file_paths[0] ?? null;

            $finding->update([
                'status' => FollowUpStatus::Done->value,
                'completed_at' => $locked->submitted_at->toDateString(),
                'completed_by' => $reviewer->id,
                'evidence_path' => $firstPath,
                'evidence_original_name' => $locked->file_names[$firstPath] ?? null,
                'evidence_notes' => $locked->notes,
                'evidence_uploaded_at' => $locked->submitted_at,
                'evidence_uploaded_by' => $locked->submitted_by,
            ]);
        });
    }

    /**
     * Tolak bukti dengan catatan → rekomendasi tetap terbuka, koperasi bisa mengunggah ulang.
     */
    public function reject(User $reviewer, CooperativeMonitoringFindingSubmission $submission, string $notes): CooperativeMonitoringFindingSubmission
    {
        if (blank($notes)) {
            throw new InvalidArgumentException('Catatan penolakan wajib diisi.');
        }

        return $this->review($reviewer, $submission, function (CooperativeMonitoringFindingSubmission $locked) use ($reviewer, $notes): void {
            $locked->update([
                'status' => FollowUpSubmissionStatus::Rejected->value,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => trim($notes),
            ]);
        });
    }

    /**
     * @param  callable(CooperativeMonitoringFindingSubmission): void  $apply
     */
    private function review(User $reviewer, CooperativeMonitoringFindingSubmission $submission, callable $apply): CooperativeMonitoringFindingSubmission
    {
        if (! $this->canReview($reviewer)) {
            throw new InvalidArgumentException('Anda tidak berwenang memverifikasi bukti tindak lanjut.');
        }

        $reviewed = DB::transaction(function () use ($submission, $apply): CooperativeMonitoringFindingSubmission {
            /** @var CooperativeMonitoringFindingSubmission $locked */
            $locked = CooperativeMonitoringFindingSubmission::query()
                ->with('finding')
                ->lockForUpdate()
                ->findOrFail($submission->getKey());

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('Pengajuan ini sudah diverifikasi.');
            }

            $apply($locked);

            return $locked->refresh();
        });

        $this->notifications->submissionReviewed($reviewed);

        return $reviewed;
    }
}
