<?php

namespace App\Exports;

use App\Models\ShuPeriod;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ShuMigrationContributionTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly ShuPeriod $period) {}

    /**
     * @return array<int, ShuMigrationContributionDataSheet|ShuMigrationContributionGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new ShuMigrationContributionDataSheet($this->period),
            new ShuMigrationContributionGuideSheet($this->period),
        ];
    }
}
