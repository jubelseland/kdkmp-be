<?php

namespace App\Notifications\Monitoring;

use App\Enums\FollowUpSubmissionStatus;
use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Models\CooperativeMonitoringFindingSubmission;
use Illuminate\Support\Str;

/**
 * Ke koperasi: bukti tindak lanjut diterima atau ditolak dinas.
 */
class FollowUpSubmissionReviewed extends MonitoringNotification
{
    public function __construct(
        public CooperativeMonitoringFindingSubmission $submission,
    ) {
        parent::__construct();
    }

    private function isAccepted(): bool
    {
        return $this->submission->status === FollowUpSubmissionStatus::Accepted;
    }

    protected function title(): string
    {
        return $this->isAccepted()
            ? 'Bukti tindak lanjut diterima'
            : 'Bukti tindak lanjut ditolak';
    }

    protected function body(): string
    {
        $recommendation = 'Rekomendasi: '.Str::limit((string) $this->submission->finding?->recommendation, 120).'.';

        if ($this->isAccepted()) {
            return $recommendation.' Rekomendasi dinyatakan selesai.';
        }

        return $recommendation.' Catatan Dinas: '.$this->submission->review_notes.' Silakan unggah ulang bukti.';
    }

    protected function url(): string
    {
        $monitoring = $this->submission->finding->monitoring;

        return MonitoringResultResource::getUrl('view', ['record' => $monitoring], panel: 'admin', tenant: $monitoring->cooperative);
    }

    protected function icon(): string
    {
        return $this->isAccepted() ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle';
    }

    protected function status(): string
    {
        return $this->isAccepted() ? 'success' : 'danger';
    }
}
