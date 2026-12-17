<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/** Membaca hasil potongan gaji dari pemberi kerja (kolom: Nomor Anggota, Dipotong). Hanya membaca, tidak menyimpan. */
class MemberCreditPayrollImport implements ToArray, WithHeadingRow
{
    /** @var list<array<string, mixed>> */
    public array $rows = [];

    public function array(array $array): void
    {
        $this->rows = $array;
    }
}
