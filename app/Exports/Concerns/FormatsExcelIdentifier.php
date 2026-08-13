<?php

namespace App\Exports\Concerns;

trait FormatsExcelIdentifier
{
    /**
     * Memaksa Excel menyimpan nilai sebagai teks (hindari notasi ilmiah pada NIK/telepon).
     */
    protected function asExcelText(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return "'".(string) $value;
    }
}
