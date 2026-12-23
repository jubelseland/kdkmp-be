<?php

declare(strict_types=1);

namespace App\Data;

readonly class SavingObligationReleaseResult
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public int $released,
        public array $errors = [],
        public int $periodYear = 0,
        public int $periodMonth = 0,
    ) {}

    public function summaryMessage(): string
    {
        $monthNames = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $monthLabel = $monthNames[$this->periodMonth] ?? (string) $this->periodMonth;

        return "Berhasil menampilkan {$this->released} tagihan untuk periode {$monthLabel} {$this->periodYear}";
    }
}
