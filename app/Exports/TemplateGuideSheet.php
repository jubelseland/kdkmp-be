<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Lembar "Petunjuk" semua templat impor: penjelasan kolom, catatan, lalu contoh isian. */
class TemplateGuideSheet extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStyles, WithTitle
{
    /**
     * @param  list<string>  $intro
     * @param  list<array{string, string, string, string}>  $columns  nama kolom, wajib?, contoh, catatan
     * @param  array<string, string>  $notes  judul => penjelasan
     * @param  list<list<string>>  $samples  baris contoh, urutan nilainya mengikuti $columns
     */
    public function __construct(
        private readonly array $intro,
        private readonly array $columns,
        private readonly array $notes,
        private readonly array $samples,
    ) {}

    public function title(): string
    {
        return 'Petunjuk';
    }

    /**
     * @return array<int, list<string>>
     */
    public function array(): array
    {
        return [
            ...array_map(fn (string $line): array => [$line], $this->intro),
            [''],
            ['Kolom', 'Wajib?', 'Contoh', 'Catatan'],
            ...$this->columns,
            [''],
            ...array_map(fn (string $title, string $text): array => [$title, '', '', $text], array_keys($this->notes), $this->notes),
            [''],
            ['Contoh isian (hanya ilustrasi, jangan disalin apa adanya)'],
            array_column($this->columns, 0),
            ...$this->samples,
        ];
    }

    /** Semua isi ditulis sebagai teks, agar NIK dan nomor telepon contoh tidak diubah Excel. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 30, 'B' => 18, 'C' => 24, 'D' => 60, 'E' => 24, 'F' => 24, 'G' => 24, 'H' => 24];
    }

    public function styles(Worksheet $sheet): array
    {
        $header = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ];

        $columnHeader = count($this->intro) + 2;
        $notesEnd = $columnHeader + count($this->columns) + 1 + count($this->notes);
        $sampleTitle = $notesEnd + 2;
        $sampleHeader = $sampleTitle + 1;
        $lastColumn = chr(ord('A') + count($this->columns) - 1);

        $sheet->getStyle('A1:D'.count($this->intro))->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
        ]);
        $sheet->getStyle("A{$columnHeader}:D{$columnHeader}")->applyFromArray($header);
        $sheet->getStyle('A'.($columnHeader + 1).":A{$notesEnd}")->getFont()->setBold(true);
        $sheet->getStyle('D'.($columnHeader + 1).":D{$notesEnd}")->getAlignment()->setWrapText(true);
        $sheet->getStyle("A{$sampleTitle}")->getFont()->setBold(true);
        $sheet->getStyle("A{$sampleHeader}:{$lastColumn}{$sampleHeader}")->applyFromArray($header);

        return [];
    }
}
