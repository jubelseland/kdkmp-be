<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Models\Member;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Lembar isian anggota; sudah terisi anggota yang tercatat agar tinggal dilengkapi. */
class MemberTemplateDataSheet extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    private const LAST_ROW = 5000;

    public function __construct(private readonly ?Cooperative $cooperative = null) {}

    public function title(): string
    {
        return 'Data Anggota';
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        if (! $this->cooperative) {
            return [];
        }

        return Member::query()
            ->where('cooperative_id', $this->cooperative->id)
            ->orderBy('full_name')
            ->get()
            ->map(fn (Member $member): array => [
                $member->full_name,
                $member->gender === 'female' ? 'P' : 'L',
                $member->nik,
                $member->phone === '-' ? null : $member->phone,
                $member->address,
                $member->join_date?->format('Y-m-d'),
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Nama Lengkap *',
            'Jenis Kelamin *',
            'NIK *',
            'No. Telepon *',
            'Alamat',
            'Tanggal Bergabung',
        ];
    }

    /** NIK dan nomor telepon ditulis sebagai teks; sebagai angka, Excel membulatkan atau membuang nol di depan. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['C', 'D'], true) && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 18, 'C' => 22, 'D' => 20, 'E' => 45, 'F' => 22];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheet->getStyle('C:D')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        $this->addValidations($sheet);

        return [];
    }

    /** Salah ketik ditolak Excel saat diisi; impor tetap memvalidasi ulang di server. */
    private function addValidations(Worksheet $sheet): void
    {
        $this->validation($sheet, 'B', DataValidation::TYPE_LIST, 'Pilih L (laki-laki) atau P (perempuan).')
            ->setShowDropDown(true)
            ->setFormula1('"L,P"');

        $this->validation($sheet, 'C', DataValidation::TYPE_TEXTLENGTH, 'NIK harus 16 digit.')
            ->setOperator(DataValidation::OPERATOR_EQUAL)
            ->setFormula1('16');

        $sheet->getStyle('F2:F'.self::LAST_ROW)->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        $this->validation($sheet, 'F', DataValidation::TYPE_DATE, 'Isi tanggal yang sah, tidak di masa depan. Contoh: 2024-01-15.')
            ->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1('DATE(1900,1,1)')
            ->setFormula2('TODAY()');
    }

    private function validation(Worksheet $sheet, string $column, string $type, string $message): DataValidation
    {
        return $sheet->getCell("{$column}2")->getDataValidation()
            ->setType($type)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Isian tidak sah')
            ->setError($message)
            ->setSqref("{$column}2:{$column}".self::LAST_ROW);
    }
}
