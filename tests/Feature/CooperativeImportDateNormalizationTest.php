<?php

use App\Imports\CooperativeImport;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

it('mengurai serial tanggal excel ke Y-m-d', function (): void {
    $import = new class extends CooperativeImport
    {
        public function parsePublic(mixed $raw): ?string
        {
            return $this->parseImportedDateCell($raw);
        }
    };

    $serial = ExcelDate::PHPToExcel(new DateTimeImmutable('1988-01-01'));

    expect($import->parsePublic($serial))->toBe('1988-01-01');
});

it('mengurai string iso tanggal berdiri', function (): void {
    $import = new class extends CooperativeImport
    {
        public function parsePublic(mixed $raw): ?string
        {
            return $this->parseImportedDateCell($raw);
        }
    };

    expect($import->parsePublic('1988-01-01'))->toBe('1988-01-01');
});

it('mengurai objek tanggal dari spreadsheet', function (): void {
    $import = new class extends CooperativeImport
    {
        public function parsePublic(mixed $raw): ?string
        {
            return $this->parseImportedDateCell($raw);
        }
    };

    expect($import->parsePublic(Carbon::parse('1988-01-15')))->toBe('1988-01-15');
});
