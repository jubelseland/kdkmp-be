<?php

namespace App\Exports;

use App\Models\Member;
use App\Models\ShuMigrationContribution;
use App\Models\ShuPeriod;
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

/** Templat jasa usaha: seluruh anggota sudah terisi, beserta angka yang pernah diimpor untuk tahun itu. */
class ShuMigrationContributionDataSheet extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    private const LAST_ROW = 5000;

    public function __construct(private readonly ShuPeriod $period) {}

    public function title(): string
    {
        return 'Jasa Usaha';
    }

    public function headings(): array
    {
        return ['no_anggota', 'nik', 'nama', 'total_belanja', 'jasa_pinjaman'];
    }

    public function collection(): Collection
    {
        $existing = ShuMigrationContribution::query()
            ->where('cooperative_id', $this->period->cooperative_id)
            ->where('period_year', $this->period->period_year)
            ->get()
            ->keyBy('member_id');

        return Member::query()
            ->where('cooperative_id', $this->period->cooperative_id)
            ->orderBy('member_number')
            ->get()
            ->map(fn (Member $member): array => [
                $member->member_number,
                $member->nik,
                $member->full_name,
                $existing->has($member->id) ? (float) $existing[$member->id]->trade_amount : null,
                $existing->has($member->id) ? (float) $existing[$member->id]->loan_interest_amount : null,
            ]);
    }

    /** Nomor anggota dan NIK ditulis sebagai teks; sebagai angka, NIK 16 digit dibulatkan Excel. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'B'], true) && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return ['B' => NumberFormat::FORMAT_TEXT];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:E1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
        ]);
        $sheet->freezePane('D2');

        $range = 'D2:E'.self::LAST_ROW;
        $sheet->getStyle($range)->getNumberFormat()->setFormatCode('#,##0');

        // Teks dan angka negatif ditolak Excel saat diisi; impor tetap memvalidasi ulang di server.
        $sheet->getCell('D2')->getDataValidation()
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
