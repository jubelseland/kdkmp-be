<?php

namespace App\Notifications\Monitoring;

use App\Filament\Superadmin\Resources\FollowUpSubmissions\FollowUpSubmissionResource;
use App\Models\CooperativeMonitoringFindingSubmission;
use Illuminate\Support\Str;

/**
 * Ke pembina/dinas: koperasi mengirim bukti tindak lanjut yang perlu diverifikasi.
 */
class FollowUpSubmissionReceived extends MonitoringNotification
{
    public function __construct(
        public CooperativeMonitoringFindingSubmission $submission,
    ) {
        parent::__construct();
    }

    protected function title(): string
    {
        return 'Bukti tindak lanjut baru dari '.($this->submission->finding?->monitoring?->cooperative?->name ?? 'koperasi');
    }

    protected function body(): string
    {
        return 'Rekomendasi: '.Str::limit((string) $this->submission->finding?->recommendation, 120)
            .'. Mohon diverifikasi.';
    }

    protected function url(): string
    {
        return FollowUpSubmissionResource::getUrl('index', panel: 'superadmin');
    }

    protected function actionLabel(): string
    {
        return 'Verifikasi';
    }

    protected function icon(): string
    {
        return 'heroicon-o-inbox-arrow-down';
    }
}
