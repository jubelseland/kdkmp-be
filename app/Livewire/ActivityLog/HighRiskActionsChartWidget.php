<?php

namespace App\Livewire\ActivityLog;

use MrAdder\FilamentLogger\Widgets\HighRiskActionsChartWidget as PackageWidget;

class HighRiskActionsChartWidget extends PackageWidget
{
    use TranslatesDatasetLabel;

    protected function datasetLabel(): string
    {
        return 'Kegiatan berisiko tinggi';
    }
}
