<?php

namespace App\Livewire\ActivityLog;

use MrAdder\FilamentLogger\Widgets\ActivityTrendChartWidget as PackageWidget;

class ActivityTrendChartWidget extends PackageWidget
{
    use TranslatesDatasetLabel;

    protected function datasetLabel(): string
    {
        return 'Aktivitas';
    }
}
