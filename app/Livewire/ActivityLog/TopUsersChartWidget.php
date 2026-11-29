<?php

namespace App\Livewire\ActivityLog;

use MrAdder\FilamentLogger\Widgets\TopUsersChartWidget as PackageWidget;

class TopUsersChartWidget extends PackageWidget
{
    use TranslatesDatasetLabel;

    protected function datasetLabel(): string
    {
        return 'Jumlah kegiatan';
    }
}
