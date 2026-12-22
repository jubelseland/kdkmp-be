<?php

namespace App\Data;

readonly class CooperativeResetPreview
{
    /**
     * @param  array<string, array<string, int>>  $counts  jumlah baris per kelompok, per tabel
     * @param  list<string>  $blockers  alasan reset ditolak
     * @param  list<string>  $warnings  hal yang perlu diketahui sebelum reset
     */
    public function __construct(
        public array $counts,
        public array $blockers,
        public array $warnings,
    ) {}

    public function total(): int
    {
        return (int) array_sum(array_map('array_sum', $this->counts));
    }

    public function isAllowed(): bool
    {
        return $this->blockers === [];
    }
}
