<?php

use App\Exports\CooperativeExport;
use App\Exports\MemberExport;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Member;
use App\Models\Village;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function readExportedSheet(object $export): Worksheet
{
    $path = tempnam(sys_get_temp_dir(), 'xls').'.xlsx';
    file_put_contents($path, Excel::raw($export, Maatwebsite\Excel\Excel::XLSX));

    $sheet = IOFactory::load($path)->getActiveSheet();
    unlink($path);

    return $sheet;
}

it('menyimpan nik dan nomor badan hukum koperasi sebagai teks penuh tanpa tanda petik', function (): void {
    $cooperative = new Cooperative([
        'name' => 'Koperasi Uji',
        'nik' => '5555555555555555',
        'legal_number' => '5555555555555555',
        'phone' => '081234567890',
        'status' => 'active',
    ]);

    $sheet = readExportedSheet(new CooperativeExport(new Collection([$cooperative])));

    foreach (['C6', 'D6', 'H6'] as $cell) {
        expect($sheet->getCell($cell)->getDataType())->toBe(DataType::TYPE_STRING);
    }

    expect($sheet->getCell('C6')->getValue())->toBe('5555555555555555')
        ->and($sheet->getCell('D6')->getValue())->toBe('5555555555555555')
        ->and($sheet->getCell('H6')->getValue())->toBe('081234567890');
});

it('menyimpan nik dan telepon anggota sebagai teks penuh tanpa tanda petik', function (): void {
    $member = new Member([
        'full_name' => 'Anggota Uji',
        'nik' => '3201234567890123',
        'phone' => '081234567890',
        'emergency_contact_phone' => '082234567890',
    ]);

    $sheet = readExportedSheet(new MemberExport(new Collection([$member])));

    expect($sheet->getCell('D6')->getValue())->toBe('3201234567890123')
        ->and($sheet->getCell('I6')->getValue())->toBe('081234567890')
        ->and($sheet->getCell('O6')->getValue())->toBe('082234567890')
        ->and($sheet->getCell('D6')->getDataType())->toBe(DataType::TYPE_STRING);
});

it('menyertakan kolom kecamatan dan desa pada export koperasi', function (): void {
    $village = new Village(['name' => 'Desa Uji']);
    $village->setRelation('district', new District(['name' => 'Kecamatan Uji']));

    $cooperative = new Cooperative(['name' => 'Koperasi Uji', 'status' => 'active']);
    $cooperative->setRelation('village', $village);

    $sheet = readExportedSheet(new CooperativeExport(new Collection([$cooperative])));

    expect($sheet->getCell('E5')->getValue())->toBe('Kecamatan')
        ->and($sheet->getCell('F5')->getValue())->toBe('Desa/Kelurahan')
        ->and($sheet->getCell('E6')->getValue())->toBe('Kecamatan Uji')
        ->and($sheet->getCell('F6')->getValue())->toBe('Desa Uji')
        ->and($sheet->getCell('K5')->getValue())->toBe('Status');
});
