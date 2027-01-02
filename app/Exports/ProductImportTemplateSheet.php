<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Satu lembar templat impor atau hasil ekspor produk: judul kolom berwarna, baris data, dan pilihan isian. */
class ProductImportTemplateSheet extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    private const LAST_ROW = 5000;

    /**
     * @param  list<string>  $headings  Judul berakhiran * wajib diisi.
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $textColumns  Judul kolom yang disimpan sebagai teks, supaya Excel tidak mengubah angkanya.
     * @param  array<string, list<string>>  $choices  Judul kolom => pilihan isiannya.
     */
    public function __construct(
        private readonly string $title,
        private readonly array $headings,
        private readonly array $rows,
        private readonly array $textColumns = [],
        private readonly array $choices = [],
    ) {}

    public function title(): string
    {
        return $this->title;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnWidths(): array
    {
        $widths = [];

        foreach ($this->headings as $index => $heading) {
            $longest = max(array_map(fn (array $row): int => mb_strlen((string) ($row[$index] ?? '')), $this->rows ?: [[]]));
            $widths[$this->column($heading)] = min(45, max(mb_strlen($heading), $longest) + 4);
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        foreach ($this->headings as $heading) {
            $sheet->getStyle($this->column($heading).'1')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => str_ends_with($heading, '*') ? 'DC2626' : '4B5563']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
        }

        foreach ($this->textColumns as $heading) {
            $column = $this->column($heading);
            $sheet->getStyle("{$column}2:{$column}".self::LAST_ROW)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        foreach ($this->choices as $heading => $options) {
            $column = $this->column($heading);
            $sheet->getCell("{$column}2")->getDataValidation()
                ->setType(DataValidation::TYPE_LIST)
                ->setAllowBlank(true)
                ->setShowDropDown(true)
                ->setShowErrorMessage(true)
                ->setErrorTitle('Isian tidak sah')
                ->setError('Pilih '.implode(' atau ', $options).'.')
                ->setFormula1('"'.implode(',', $options).'"')
                ->setSqref("{$column}2:{$column}".self::LAST_ROW);
        }

        $sheet->freezePane('A2');

        return [];
    }

    private function column(string $heading): string
    {
        return Coordinate::stringFromColumnIndex((int) array_search($heading, $this->headings, true) + 1);
    }
}
