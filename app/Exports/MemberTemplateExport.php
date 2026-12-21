<?php

namespace App\Exports;

use App\Models\Cooperative;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MemberTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly ?Cooperative $cooperative = null) {}

    /**
     * @return array<int, MemberTemplateDataSheet|MemberTemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new MemberTemplateDataSheet($this->cooperative),
            new MemberTemplateGuideSheet,
        ];
    }
}
