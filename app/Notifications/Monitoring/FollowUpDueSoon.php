<?php

namespace App\Notifications\Monitoring;

use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Models\CooperativeMonitoring;

/**
 * Ke koperasi: batas tindak lanjut rekomendasi sudah dekat.
 */
class FollowUpDueSoon extends MonitoringNotification
{
    public function __construct(
        public CooperativeMonitoring $monitoring,
        public int $openRecommendations,
        public int $daysLeft,
    ) {
        parent::__construct();
    }

    protected function title(): string
    {
        return 'Batas tindak lanjut tinggal '.$this->daysLeft.' hari';
    }

    protected function body(): string
    {
        return $this->openRecommendations.' rekomendasi monitoring '
            .($this->monitoring->reportingPeriod?->label() ?? '')
            .' belum ditindaklanjuti. Batas waktu '
            .$this->monitoring->follow_up_due_at?->translatedFormat('d F Y').'.';
    }

    protected function url(): string
    {
        return MonitoringResultResource::getUrl('view', ['record' => $this->monitoring], panel: 'admin', tenant: $this->monitoring->cooperative);
    }

    protected function actionLabel(): string
    {
        return 'Unggah bukti';
    }

    protected function icon(): string
    {
        return 'heroicon-o-clock';
    }

    protected function status(): string
    {
        return 'warning';
    }
}
