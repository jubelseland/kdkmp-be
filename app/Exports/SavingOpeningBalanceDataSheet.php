<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Models\Member;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Lembar isian: seluruh anggota koperasi sudah terisi, pengurus tinggal mengisi nominal. */
class SavingOpeningBalanceDataSheet extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    private const LAST_ROW = 5000;

    public function __construct(private readonly Cooperative $cooperative) {}

    public function title(): string
    {
        return 'Saldo Awal';
    }

    public function headings(): array
    {
        return ['no_anggota', 'nama', 'simpanan_pokok', 'simpanan_wajib', 'simpanan_sukarela'];
    }

    public function collection(): Collection
    {
        return Member::query()
            ->where('cooperative_id', $this->cooperative->id)
            ->orderBy('member_number')
            ->get()
            ->map(fn (Member $member): array => [$member->member_number, $member->full_name, null, null, null]);
    }

    /** Nomor anggota ditulis sebagai teks; sebagai angka, nol di depannya hilang. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getColumn() === 'A' && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return ['A' => NumberFormat::FORMAT_TEXT];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:E1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
        ]);
        $sheet->freezePane('C2');

        $range = 'C2:E'.self::LAST_ROW;
        $sheet->getStyle($range)->getNumberFormat()->setFormatCode('#,##0');

        // Teks dan angka negatif ditolak Excel saat diisi; impor tetap memvalidasi ulang di server.
        $sheet->getCell('C2')->getDataValidation()
            ->setType(DataValidation::TYPE_DECIMAL)
            ->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL)
            ->setFormula1('0')
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Isian tidak sah')
            ->setError('Isi angka rupiah, nol atau lebih. Jangan menulis "Rp".')
            ->setSqref($range);

        return [];
    }
}
