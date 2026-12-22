<?php

namespace App\Data;

readonly class CooperativeResetExport
{
    /**
     * @param  array<string, int>  $rows  jumlah baris yang diekspor per tabel
     */
    public function __construct(
        public string $disk,
        public string $path,
        public array $rows,
        public int $deletedFiles = 0,
        public int $failedFiles = 0,
    ) {}

    public function total(): int
    {
        return (int) array_sum($this->rows);
    }
}
