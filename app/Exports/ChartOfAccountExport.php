<?php

namespace App\Exports;

use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ChartOfAccountExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private const LAST_COLUMN = 'K';

    private ?Collection $records = null;

    private int $rowNumber = 0;

    public function __construct(protected Builder $query) {}

    public function startCell(): string
    {
        return 'A5';
    }

    public function collection(): Collection
    {
        return $this->records ??= $this->query->with(['parent', 'cooperative'])->get();
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'No',
            'Kode',
            'Nama Akun',
            'Tipe',
            'Kategori',
            'Saldo Normal',
            'Arus Kas',
            'Akun Induk',
            'Level',
            'Lingkup',
            'Status',
        ];
    }

    /**
     * @param  ChartOfAccount  $account
     * @return array<int, int|string>
     */
    public function map($account): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $account->code,
            str_repeat('    ', max(0, ($account->level ?? 1) - 1)).$account->name,
            $account->account_type_label,
            $account->category ?? '-',
            $account->normal_balance_label,
            $this->cashFlowLabel($account->cash_flow_category),
            $account->parent ? "{$account->parent->code} - {$account->parent->name}" : '-',
            $account->level,
            $account->cooperative?->name ?? 'Global',
            $account->is_active ? 'Aktif' : 'Nonaktif',
        ];
    }

    protected function cashFlowLabel(?string $category): string
    {
        return match ($category) {
            'cash_equivalent' => 'Kas / Setara Kas',
            'operating' => 'Operasi',
            'investing' => 'Investasi',
            'financing' => 'Pendanaan',
            default => '-',
        };
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 8,
            'B' => 14,
            'C' => 45,
            'D' => 14,
            'E' => 28,
            'F' => 14,
            'G' => 20,
            'H' => 40,
            'I' => 8,
            'J' => 28,
            'K' => 12,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $last = self::LAST_COLUMN;
        $cooperativeName = Filament::getTenant()?->name ?? 'Semua Koperasi';

        $titles = [
            1 => ['DAFTAR KODE AKUN (CHART OF ACCOUNTS)', 16, 30],
            2 => [$cooperativeName, 14, 25],
            3 => ['Tanggal Export: '.Carbon::now()->format('d F Y H:i:s'), 12, 20],
        ];

        foreach ($titles as $row => [$text, $size, $height]) {
            $sheet->setCellValue("A{$row}", $text);
            $sheet->mergeCells("A{$row}:{$last}{$row}");
            $sheet->getStyle("A{$row}")->applyFromArray([
                'font' => ['bold' => $row < 3, 'size' => $size],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        $sheet->getRowDimension(4)->setRowHeight(10);

        $sheet->getStyle("A5:{$last}5")->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(25);

        $count = $this->collection()->count();
        $lastRow = $count + 5;

        if ($count > 0) {
            for ($row = 6; $row <= $lastRow; $row++) {
                $sheet->getCell("B{$row}")->setValueExplicit(
                    (string) $sheet->getCell("B{$row}")->getValue(),
                    DataType::TYPE_STRING
                );
            }

            $sheet->getStyle("A6:{$last}{$lastRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E5E7EB'],
                    ],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
            ]);
            $sheet->getStyle("A6:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I6:I{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("C{$totalRow}", "Total: {$count} Akun");
            $sheet->mergeCells("C{$totalRow}:{$last}{$totalRow}");
            $sheet->getStyle("C{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("A{$totalRow}:{$last}{$totalRow}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }

        $sheet->freezePane('A6');

        return [];
    }

    public function title(): string
    {
        return 'Kode Akun';
    }
}
