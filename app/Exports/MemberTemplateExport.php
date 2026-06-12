<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MemberTemplateExport implements WithMultipleSheets
{
    /**
     * @return array<int, MemberTemplateDataSheet|MemberTemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new MemberTemplateDataSheet,
            new MemberTemplateGuideSheet,
        ];
    }
}
