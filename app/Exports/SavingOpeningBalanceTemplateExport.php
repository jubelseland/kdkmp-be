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
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/** Templat saldo awal: seluruh anggota koperasi sudah terisi, pengurus tinggal mengisi nominal. */
class SavingOpeningBalanceTemplateExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings
{
    public function __construct(private readonly Cooperative $cooperative) {}

    public function headings(): array
    {
        return ['no_anggota', 'nik', 'nama', 'simpanan_pokok', 'simpanan_wajib', 'simpanan_sukarela'];
    }

    public function collection(): Collection
    {
        return Member::query()
            ->where('cooperative_id', $this->cooperative->id)
            ->orderBy('member_number')
            ->get()
            ->map(fn (Member $member): array => [$member->member_number, $member->nik, $member->full_name, null, null, null]);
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
}
