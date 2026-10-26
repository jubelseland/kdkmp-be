<?php

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Menyimpan kolom identifier (NIK, telepon, nomor badan hukum) sebagai teks murni
 * agar Excel tidak meringkasnya menjadi notasi ilmiah dan tanpa tanda petik.
 * Digunakan bersama interface WithCustomValueBinder pada kelas export.
 */
trait FormatsExcelIdentifier
{
    /**
     * Huruf kolom yang harus disimpan sebagai teks.
     *
     * @return array<int, string>
     */
    abstract protected function textColumns(): array;

    protected function asExcelText(mixed $value): string
    {
        return $value === null ? '' : (string) $value;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_scalar($value) && $value !== '' && in_array($cell->getColumn(), $this->textColumns(), true)) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return (new DefaultValueBinder)->bindValue($cell, $value);
    }
}
