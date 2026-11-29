<?php

namespace App\Livewire\ActivityLog;

use MrAdder\FilamentLogger\Widgets\TopEventsChartWidget as PackageWidget;

class TopEventsChartWidget extends PackageWidget
{
    use TranslatesDatasetLabel;

    protected function datasetLabel(): string
    {
        return 'Jumlah kegiatan';
    }
}
