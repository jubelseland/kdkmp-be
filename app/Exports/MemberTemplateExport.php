<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MemberTemplateExport implements Export, WithMultipleSheets
{
    /**
     * @return array<int, MemberTemplateDataSheet|MemberTemplateGuideSheet|MemberTemplateOptionsSheet>
     */
    public function sheets(): array
    {
        return [
            new MemberTemplateDataSheet,
            new MemberTemplateGuideSheet,
            new MemberTemplateOptionsSheet,
        ];
    }
}
