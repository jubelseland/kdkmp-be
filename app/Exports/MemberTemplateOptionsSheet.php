<?php

namespace App\Exports;

use App\Enums\Education;
use App\Enums\Occupation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Daftar pilihan yang menjadi sumber dropdown di sheet "Data Anggota".
 */
class MemberTemplateOptionsSheet implements FromArray, WithColumnWidths, WithHeadings, WithStyles, WithTitle
{
    public const TITLE = 'Pilihan';

    public function title(): string
    {
        return self::TITLE;
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        $occupations = array_values(Occupation::options());
        $educations = array_values(Education::options());

        return array_map(
            fn (int $index): array => [$occupations[$index] ?? '', $educations[$index] ?? ''],
            range(0, max(count($occupations), count($educations)) - 1),
        );
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['Pekerjaan', 'Pendidikan'];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 32, 'B' => 28];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
