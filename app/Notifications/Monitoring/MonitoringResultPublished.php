<?php

namespace App\Notifications\Monitoring;

use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Models\CooperativeMonitoring;

/**
 * Ke koperasi: hasil monitoring dinas tersedia / ada rekomendasi baru.
 */
class MonitoringResultPublished extends MonitoringNotification
{
    public function __construct(
        public CooperativeMonitoring $monitoring,
        public int $newRecommendations,
        public bool $isFirstPublication,
    ) {
        parent::__construct();
    }

    protected function title(): string
    {
        $period = $this->monitoring->reportingPeriod?->label() ?? '';

        return $this->isFirstPublication
            ? 'Hasil monitoring '.$period.' tersedia'
            : 'Rekomendasi baru dari monitoring '.$period;
    }

    protected function body(): string
    {
        $due = $this->monitoring->follow_up_due_at?->translatedFormat('d F Y');

        return $this->newRecommendations.' rekomendasi dari Dinas Koperasi perlu ditindaklanjuti'
            .($due ? ' paling lambat '.$due : '')
            .'. Unggah bukti tindak lanjut di menu Hasil Monitoring.';
    }

    protected function url(): string
    {
        return MonitoringResultResource::getUrl('view', ['record' => $this->monitoring], panel: 'admin', tenant: $this->monitoring->cooperative);
    }

    protected function actionLabel(): string
    {
        return 'Lihat hasil monitoring';
    }
}
